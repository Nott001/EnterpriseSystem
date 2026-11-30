<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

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
