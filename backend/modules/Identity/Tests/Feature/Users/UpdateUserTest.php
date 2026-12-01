<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Contracts\UserAccountExtension;
use Modules\Identity\Contracts\UserAccountExtensionSlot;
use Modules\Identity\Infrastructure\Mail\EmailChangedMail;
use Modules\Identity\Infrastructure\Persistence\PasswordResetRepository;
use Modules\Shared\Domain\Clock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('shows a user with an ETag', function (): void {
    $this->signInAs(['AUDITOR']);
    $user = $this->makeUser(['CASHIER'], ['username' => 'ana.cruz']);

    $this->getJson('/api/v1/users/'.$user->ulid)
        ->assertOk()
        ->assertHeader('ETag', '"'.$user->ulid.':1"')
        ->assertJsonPath('meta.etag', '"'.$user->ulid.':1"')
        ->assertJsonPath('data.username', 'ana.cruz')
        // Auditors hold catalog.read, so Catalog's terminals section shows (ADR 029 item 3); this user has none.
        ->assertJsonPath('data.extensions.terminals.data.terminals', []);
});

it('shows only the extensions the viewer may see', function (): void {
    $slot = app(UserAccountExtensionSlot::class);
    foreach ([['pos', 'users.read'], ['payroll', 'payroll.approve']] as [$key, $permission]) {
        $slot->register(new class($key, $permission) implements UserAccountExtension
        {
            public function __construct(private string $k, private string $p) {}

            public function key(): string
            {
                return $this->k;
            }

            public function title(): string
            {
                return strtoupper($this->k);
            }

            public function permission(): string
            {
                return $this->p;
            }

            public function data(string $userUlid): array
            {
                return ['for' => $userUlid];
            }
        });
    }
    $this->signInAs(['AUDITOR']);
    $user = $this->makeUser(['CASHIER']);

    $this->getJson('/api/v1/users/'.$user->ulid)
        ->assertOk()
        ->assertJsonPath('data.extensions.pos', ['title' => 'POS', 'data' => ['for' => $user->ulid]])
        ->assertJsonMissingPath('data.extensions.payroll');
});

it('answers 404 for an unknown user', function (): void {
    $this->signInAs(['AUDITOR']);

    $this->getJson('/api/v1/users/01JD5Z8Q3N4M6P7R8S9T0V1W2X')->assertNotFound();
    $this->getJson('/api/v1/users/not-a-ulid')->assertNotFound();
});

it('needs If-Match to update', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER']);

    $this->patchJson('/api/v1/users/'.$user->ulid, ['display_name' => 'New Name'])->assertStatus(428);
});

it('rejects a stale ETag', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER']);

    $this->withHeader('If-Match', '"'.$user->ulid.':0"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['display_name' => 'New Name'])->assertStatus(412);
});

it('updates the display name and email and returns a new ETag', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER'], ['display_name' => 'Old Name', 'email' => 'old@example.test']);

    $this->withHeader('If-Match', '"'.$user->ulid.':1"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['display_name' => ' New Name ', 'email' => 'NEW@example.test'])
        ->assertOk()
        ->assertHeader('ETag', '"'.$user->ulid.':2"')
        ->assertJsonPath('data.display_name', 'New Name')
        ->assertJsonPath('data.email', 'new@example.test');

    $row = DB::table('aud_logs')->where('action', 'user.updated')->first();
    expect($row)->not->toBeNull()
        ->and($row->subject_ulid)->toBe($user->ulid)
        ->and((string) $row->changes)->not->toContain('new@example.test')->not->toContain('New Name');
});

it('can clear the email', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER'], ['email' => 'old@example.test']);

    $this->withHeader('If-Match', '"'.$user->ulid.':1"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['email' => null])
        ->assertOk()->assertJsonPath('data.email', null);
});

it('rejects an email used by another account', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $this->makeUser(['CASHIER'], ['email' => 'taken@example.test']);
    $user = $this->makeUser(['CASHIER'], ['email' => 'mine@example.test']);

    $this->withHeader('If-Match', '"'.$user->ulid.':1"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['email' => 'Taken@example.test'])
        ->assertStatus(422)->assertJsonPath('code', 'EMAIL_TAKEN');
});

it('allows only display_name and email', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER']);

    $this->withHeader('If-Match', '"'.$user->ulid.':1"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['username' => 'renamed', 'status' => 'disabled'])
        ->assertStatus(422)->assertJsonValidationErrors(['username', 'status']);
});

it('keeps an IT Admin away from accounts that hold a privileged role', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $admin = $this->makeUser(['ADMIN'], ['email' => 'admin@example.test']);

    $this->withHeader('If-Match', '"'.$admin->ulid.':1"')
        ->patchJson('/api/v1/users/'.$admin->ulid, ['email' => 'attacker@example.test'])
        ->assertStatus(422)->assertJsonPath('code', 'ROLE_GRANT_FORBIDDEN');
});

it('needs users.manage to update', function (): void {
    $this->signInAs(['AUDITOR']);
    $user = $this->makeUser(['CASHIER']);

    $this->withHeader('If-Match', '"'.$user->ulid.':1"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['display_name' => 'X Y'])->assertForbidden();
});

it('invalidates pending reset links when the email changes, but not for a display-name edit', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER'], ['email' => 'old@example.test']);
    $resets = app(PasswordResetRepository::class);
    $resets->create($user->id, str_repeat('a', 64), app(Clock::class)->now()->modify('+1 hour'));

    $this->withHeader('If-Match', '"'.$user->ulid.':1"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['display_name' => 'Renamed Person', 'email' => 'OLD@example.test'])->assertOk();
    expect(DB::table('iam_password_resets')->where('user_id', $user->id)->count())->toBe(1);

    $this->withHeader('If-Match', '"'.$user->ulid.':2"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['email' => 'new@example.test'])->assertOk();
    expect(DB::table('iam_password_resets')->where('user_id', $user->id)->count())->toBe(0);
});

// Spec 05 security review, finding 4: an email change followed by a forced reset would send the link to the
// new address, so the old address is told about the change.
it('tells the old address, after the response, that the email was changed', function (): void {
    Mail::fake();
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER'], ['email' => 'old@example.test']);

    $this->withHeader('If-Match', '"'.$user->ulid.':1"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['email' => 'new@example.test'])->assertOk();

    Mail::assertSent(EmailChangedMail::class, fn ($m) => $m->hasTo('old@example.test') && ! $m->hasTo('new@example.test'));
});

it('sends no email-change notice when the email stays the same or there was none', function (): void {
    Mail::fake();
    $this->signInAs(['IT_ADMIN']);
    $same = $this->makeUser(['CASHIER'], ['email' => 'same@example.test']);
    $none = $this->makeUser(['CASHIER'], ['email' => null]);

    $this->withHeader('If-Match', '"'.$same->ulid.':1"')
        ->patchJson('/api/v1/users/'.$same->ulid, ['email' => 'SAME@example.test', 'display_name' => 'Renamed'])->assertOk();
    $this->withHeader('If-Match', '"'.$none->ulid.':1"')
        ->patchJson('/api/v1/users/'.$none->ulid, ['email' => 'first@example.test'])->assertOk();

    Mail::assertNotSent(EmailChangedMail::class);
});
