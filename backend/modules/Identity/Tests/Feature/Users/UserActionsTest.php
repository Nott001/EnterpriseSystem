<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\PasswordResetRepository;
use Modules\Identity\Tests\Feature\Account\Support\Mfa;
use Modules\Identity\Tests\Feature\Account\Support\SessionRows;
use Modules\Identity\Tests\Feature\Users\Support\Fixtures;
use Modules\Identity\Tests\Feature\Users\Support\RecordingPasswordResetLinks;
use Modules\Shared\Domain\Clock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

beforeEach(function (): void {
    config(['session.driver' => 'database']);
    $this->resetLinks = RecordingPasswordResetLinks::install();
});

it('disables a user only with a reason, ends their sessions and audits it', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER']);
    SessionRows::signedIn($user);
    app(PasswordResetRepository::class)->create($user->id, str_repeat('b', 64), app(Clock::class)->now()->modify('+1 hour'));

    $this->postJson('/api/v1/users/'.$user->ulid.'/disable')->assertStatus(422)->assertJsonValidationErrors(['reason']);
    $this->postJson('/api/v1/users/'.$user->ulid.'/disable', ['reason' => 'Left the company'])
        ->assertOk()->assertJsonPath('data.status', 'disabled');

    expect(SessionRows::idsOf($user))->toBe([])
        ->and(DB::table('iam_password_resets')->where('user_id', $user->id)->count())->toBe(0)
        ->and(Fixtures::auditCount('user.disabled', $user->ulid))->toBe(1)
        ->and(DB::table('aud_logs')->where('action', 'user.disabled')->value('reason'))->toBe('Left the company');
});

it('signs a disabled user out of an existing session', function (): void {
    $user = $this->makeUser(['CASHIER']);
    $session = SessionRows::signedIn($user);
    DB::table('iam_users')->where('id', $user->id)->update(['status' => 'disabled']);

    SessionRows::asCookie($this, $session)->getJson('/api/v1/me/sessions')->assertUnauthorized();
});

it('refuses to disable oneself', function (): void {
    $actor = $this->signInAs(['IT_ADMIN']);

    $this->postJson('/api/v1/users/'.$actor->ulid.'/disable', ['reason' => 'Bye'])
        ->assertStatus(422)->assertJsonPath('code', 'USER_SELF_MODIFICATION');
});

it('enables a disabled user', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER'], ['status' => 'disabled']);

    $this->postJson('/api/v1/users/'.$user->ulid.'/enable')->assertOk()->assertJsonPath('data.status', 'active');
    expect(Fixtures::auditCount('user.enabled', $user->ulid))->toBe(1);
});

it('unlocks a locked user', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER']);
    DB::table('iam_users')->where('id', $user->id)->update([
        'failed_attempts' => 5,
        'locked_until' => app(Clock::class)->now()->modify('+15 minutes')->format('Y-m-d H:i:s.u'),
    ]);

    $this->postJson('/api/v1/users/'.$user->ulid.'/unlock')->assertOk()->assertJsonPath('data.locked_until', null);

    $user->refresh();
    expect($user->failed_attempts)->toBe(0)
        ->and($user->locked_until)->toBeNull()
        ->and(Fixtures::auditCount('user.unlocked', $user->ulid))->toBe(1);
});

it('forces a password reset: sets the flag and sends the reset link', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER'], ['email' => 'cashier@example.test']);

    $this->postJson('/api/v1/users/'.$user->ulid.'/force-password-reset')
        ->assertOk()->assertJsonPath('data.must_change_password', true);

    expect($this->resetLinks->sentTo)->toBe([$user->ulid])
        ->and(Fixtures::auditCount('user.password_reset_forced', $user->ulid))->toBe(1);
});

it('forces a password change without a link when the user has no email', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER']);

    $this->postJson('/api/v1/users/'.$user->ulid.'/force-password-reset')
        ->assertOk()->assertJsonPath('data.must_change_password', true);
    expect($this->resetLinks->sentTo)->toBe([]);
});

it('revokes all of a user\'s sessions', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER']);
    SessionRows::signedIn($user);
    SessionRows::signedIn($user, '192.0.2.30', 'Edge');

    $this->postJson('/api/v1/users/'.$user->ulid.'/revoke-sessions')->assertOk();

    expect(SessionRows::idsOf($user))->toBe([])
        ->and(Fixtures::auditCount('user.sessions_revoked', $user->ulid))->toBe(1);
});

it('resets MFA only with re-authentication and a reason', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['HR']);
    Mfa::enrol($user);
    app(MfaRepository::class)->replaceRecoveryCodes($user->id, ['AAAAA-BBBBB']);
    SessionRows::signedIn($user);

    $this->postJson('/api/v1/users/'.$user->ulid.'/reset-mfa', ['reason' => 'Lost phone'])
        ->assertUnauthorized()->assertJsonPath('code', 'REAUTH_REQUIRED');

    $this->satisfyReauth();
    $this->postJson('/api/v1/users/'.$user->ulid.'/reset-mfa')->assertStatus(422)->assertJsonValidationErrors(['reason']);
    $this->postJson('/api/v1/users/'.$user->ulid.'/reset-mfa', ['reason' => 'Lost phone'])
        ->assertOk()->assertJsonPath('data.mfa_enrolled', false);

    // The next sign-in of this HR user therefore lands in forced enrolment (ADR 018 step 3).
    expect(app(MfaRepository::class)->get($user->id))->toBeNull()
        ->and(app(MfaRepository::class)->remainingRecoveryCodes($user->id))->toBe(0)
        ->and(SessionRows::idsOf($user))->toBe([])
        ->and(Fixtures::auditCount('user.mfa_reset', $user->ulid))->toBe(1);
});

it('keeps an IT Admin away from privileged accounts for takeover-capable actions', function (string $action, array $body): void {
    $this->signInAs(['IT_ADMIN']);
    $this->satisfyReauth();
    $admin = $this->makeUser(['ADMIN'], ['email' => 'admin@example.test']);
    $this->makeUser(['SUPER_ADMIN']);

    $this->postJson('/api/v1/users/'.$admin->ulid.'/'.$action, $body)
        ->assertStatus(422)->assertJsonPath('code', 'ROLE_GRANT_FORBIDDEN');
})->with([
    'disable' => ['disable', ['reason' => 'x']],
    'reset MFA' => ['reset-mfa', ['reason' => 'x']],
    'force password reset' => ['force-password-reset', []],
]);

it('lets an IT Admin unlock a privileged account and end its sessions', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $admin = $this->makeUser(['ADMIN']);

    $this->postJson('/api/v1/users/'.$admin->ulid.'/unlock')->assertOk();
    $this->postJson('/api/v1/users/'.$admin->ulid.'/revoke-sessions')->assertOk();
});

it('needs users.manage for every action', function (string $action): void {
    $this->signInAs(['AUDITOR']);
    $this->satisfyReauth();
    $user = $this->makeUser(['CASHIER']);

    $this->postJson('/api/v1/users/'.$user->ulid.'/'.$action, ['reason' => 'x'])->assertForbidden();
})->with(['disable', 'enable', 'unlock', 'reset-mfa', 'force-password-reset', 'revoke-sessions']);

it('answers 404 for an unknown user', function (): void {
    $this->signInAs(['IT_ADMIN']);

    $this->postJson('/api/v1/users/01JD5Z8Q3N4M6P7R8S9T0V1W2X/unlock')->assertNotFound();
});

it('sends the user ETag on every action and bumps it when the user changes', function (string $action, array $body, int $version): void {
    $this->signInAs(['IT_ADMIN']);
    $this->satisfyReauth();
    $user = $this->makeUser(['CASHIER'], ['email' => 'cashier@example.test']);
    Mfa::enrol($user);

    $this->postJson('/api/v1/users/'.$user->ulid.'/'.$action, $body)
        ->assertOk()
        ->assertHeader('ETag', '"'.$user->ulid.':'.$version.'"')
        ->assertJsonPath('meta.etag', '"'.$user->ulid.':'.$version.'"');
})->with([
    'disable' => ['disable', ['reason' => 'Left'], 2],
    'unlock' => ['unlock', [], 2],
    'reset MFA' => ['reset-mfa', ['reason' => 'Lost phone'], 2],
    'force password reset' => ['force-password-reset', [], 2],
    'revoke sessions (no change to the resource)' => ['revoke-sessions', [], 1],
]);

it('sends the ETag on create and on enable', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $disabled = $this->makeUser(['CASHIER'], ['status' => 'disabled']);

    $this->postJson('/api/v1/users/'.$disabled->ulid.'/enable')->assertOk()->assertHeader('ETag', '"'.$disabled->ulid.':2"');
    $created = $this->postJson('/api/v1/users', Fixtures::newUserBody())->assertCreated();
    expect($created->headers->get('ETag'))->toBe('"'.$created->json('data.id').':1"');
});
