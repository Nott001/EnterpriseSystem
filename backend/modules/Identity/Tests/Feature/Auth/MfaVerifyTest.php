<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

pest()->group('control:AUTH-05', 'control:SESS-02');

beforeEach(function (): void {
    $this->setUpAuth();
    $this->user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->enrollMfa($this->user);
});

it('completes the sign-in with a valid TOTP code and changes the session ID', function (): void {
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertJsonPath('data.status', 'mfa_required');
    $pendingId = $this->sessionId;

    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $this->totpNow()])
        ->assertOk()->assertExactJson(['data' => ['status' => 'ok']]);

    expect($this->sessionId)->not->toBe($pendingId)
        ->and(DB::table('sessions')->where('id', $pendingId)->exists())->toBeFalse()
        ->and($this->sessionValue('auth.stage'))->toBe('complete')
        ->and($this->sessionValue('auth.pending_user_id'))->toBeNull()
        ->and(DB::table('sessions')->where('id', $this->sessionId)->value('user_id'))->toBe($this->user->id);
    $this->send('GET', '/api/v1/auth/me')->assertOk();
    $rows = $this->auditRows('auth.mfa_verified');
    expect($rows)->toHaveCount(1)->and($rows[0]->outcome)->toBe('success');
});

it('moves on to the password change after MFA when the flag is set', function (): void {
    $this->user->must_change_password = true;
    $this->user->save();
    $this->login('ana.cruz', self::TEST_PASSWORD);

    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $this->totpNow()])
        ->assertOk()->assertJsonPath('data.status', 'password_change_required');
    expect($this->sessionValue('auth.stage'))->toBe('password_change');
});

it('rejects a code that was already used in the same time step', function (): void {
    $code = $this->totpNow();
    $this->login('ana.cruz', self::TEST_PASSWORD);
    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $code])->assertOk();

    $this->send('POST', '/api/v1/auth/logout')->assertNoContent();
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertJsonPath('data.status', 'mfa_required');
    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $code])
        ->assertStatus(401)->assertJsonPath('code', 'AUTH_MFA_INVALID');
});

it('accepts a recovery code once', function (): void {
    app(MfaRepository::class)->replaceRecoveryCodes($this->user->id, ['ABCDE-FGHJK', 'LMNPQ-RSTUV']);

    $this->login('ana.cruz', self::TEST_PASSWORD);
    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => 'abcde fghjk'])->assertOk();
    $this->send('POST', '/api/v1/auth/logout')->assertNoContent();

    $this->login('ana.cruz', self::TEST_PASSWORD);
    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => 'ABCDE-FGHJK'])->assertStatus(401)->assertJsonPath('code', 'AUTH_MFA_INVALID');
});

it('rejects a wrong code with 401 and audits the failure', function (): void {
    $this->login('ana.cruz', self::TEST_PASSWORD);

    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => '000000'])->assertStatus(401)->assertJsonPath('code', 'AUTH_MFA_INVALID');

    expect($this->sessionValue('auth.stage'))->toBe('pending_mfa');
    $rows = $this->auditRows('auth.mfa_verified');
    expect($rows)->toHaveCount(1)->and($rows[0]->outcome)->toBe('failed')->and($rows[0]->subject_ulid)->toBe($this->user->ulid)
        ->and($rows[0]->changes)->toBeNull();
});

it('answers 401 when no sign-in is waiting for MFA', function (): void {
    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $this->totpNow()])->assertStatus(401);
});

it('ends a pending sign-in when the account was disabled meanwhile', function (): void {
    $this->login('ana.cruz', self::TEST_PASSWORD);
    DB::table('iam_users')->where('id', $this->user->id)->update(['status' => 'disabled']);

    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $this->totpNow()])->assertStatus(401);
    expect($this->sessionValue('auth.stage'))->toBeNull();
});

// Security review (Spec 05): wrong codes count toward the ADR 020 lockout, so knowing the password is not
// enough to guess the second factor from many addresses.
it('locks the account after five wrong codes and ends the pending sign-in', function (): void {
    $this->login('ana.cruz', self::TEST_PASSWORD);
    for ($i = 0; $i < 4; $i++) {
        $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => '000000'])->assertStatus(401)->assertJsonPath('code', 'AUTH_MFA_INVALID');
    }

    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => '000000'])
        ->assertStatus(423)->assertJsonPath('code', 'AUTH_LOCKED')->assertHeader('Retry-After', '900');

    expect($this->user->fresh()->locked_until)->not->toBeNull()
        ->and($this->sessionValue('auth.pending_user_id'))->toBeNull()
        ->and($this->auditRows('auth.locked'))->toHaveCount(1);
    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $this->totpNow()])->assertStatus(401);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertStatus(423);
});

it('counts wrong codes and wrong passwords in the same window', function (): void {
    for ($i = 0; $i < 3; $i++) {
        $this->login('ana.cruz', 'wrong password!')->assertStatus(401);
    }
    $this->login('ana.cruz', self::TEST_PASSWORD);
    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => '000000'])->assertStatus(401);

    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => '111111'])->assertStatus(423);
});

it('resets the failure count after a successful second step', function (): void {
    $this->login('ana.cruz', self::TEST_PASSWORD);
    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => '000000'])->assertStatus(401);
    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $this->totpNow()])->assertOk();

    expect($this->user->fresh()->failed_attempts)->toBe(0);
});
