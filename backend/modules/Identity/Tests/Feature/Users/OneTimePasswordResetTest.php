<?php

declare(strict_types=1);

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\PasswordResetRepository;
use Modules\Identity\Infrastructure\Persistence\TrustedDeviceRepository;
use Modules\Identity\Tests\Feature\Account\Support\SessionRows;
use Modules\Identity\Tests\Feature\Users\Support\Fixtures;
use Modules\Identity\Tests\Feature\Users\Support\RecordingPasswordResetLinks;
use Modules\Shared\Domain\Clock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

// ADR 041: an administrator resets a password to a one-time password shown once, for accounts whose email
// cannot receive a reset link (demo accounts, the preview's email sandbox).
beforeEach(function (): void {
    config(['session.driver' => 'database']);
    $this->resetLinks = RecordingPasswordResetLinks::install();
});

it('sets a one-time password, shows it once, ends sessions and trusted devices, and audits without it', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $this->satisfyReauth();
    $user = $this->makeUser(['CASHIER'], ['email' => 'cashier@example.test']);
    SessionRows::signedIn($user);
    app(TrustedDeviceRepository::class)->issue($user->id);
    app(PasswordResetRepository::class)->create($user->id, str_repeat('c', 64), app(Clock::class)->now()->modify('+1 hour'));

    $response = $this->postJson('/api/v1/users/'.$user->ulid.'/one-time-password')
        ->assertOk()
        ->assertJsonPath('data.must_change_password', true)
        ->assertHeader('Cache-Control', 'no-store, private');
    $password = (string) $response->json('meta.one_time_password');

    $user->refresh();
    expect(strlen($password))->toBeGreaterThanOrEqual(12)
        ->and(app(Hasher::class)->check($password, (string) $user->password_hash))->toBeTrue()
        ->and(SessionRows::idsOf($user))->toBe([])
        ->and(DB::table('iam_trusted_devices')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('iam_password_resets')->where('user_id', $user->id)->count())->toBe(0)
        ->and($this->resetLinks->sentTo)->toBe([])
        ->and(Fixtures::auditCount('user.password_reset_one_time', $user->ulid))->toBe(1)
        ->and(DB::table('aud_logs')->where('action', 'user.password_reset_one_time')->get()->toJson())->not->toContain($password);
});

it('needs a recent re-authentication', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER']);

    $this->postJson('/api/v1/users/'.$user->ulid.'/one-time-password')->assertStatus(401)->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('refuses your own account and, without users.grant_privileged, a privileged account', function (): void {
    $admin = $this->signInAs(['IT_ADMIN']);
    $this->satisfyReauth();
    $auditor = $this->makeUser(['AUDITOR']);

    $this->postJson('/api/v1/users/'.$admin->ulid.'/one-time-password')->assertStatus(422)->assertJsonPath('code', 'USER_SELF_MODIFICATION');
    $this->postJson('/api/v1/users/'.$auditor->ulid.'/one-time-password')->assertStatus(422)->assertJsonPath('code', 'ROLE_GRANT_FORBIDDEN');
});

it('is refused without users.manage', function (): void {
    $this->signInAs(['HR']);
    $this->satisfyReauth();
    $user = $this->makeUser(['CASHIER']);

    $this->postJson('/api/v1/users/'.$user->ulid.'/one-time-password')->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
});
