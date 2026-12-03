<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Tests\Feature\Account\Support\Mfa;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:AUTH-05');

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-01T08:00:00Z')));
});

it('starts enrolment with a secret and an otpauth URI', function (): void {
    $user = $this->signInAs(['EMPLOYEE'], ['username' => 'ana.cruz']);

    $response = $this->postJson('/api/v1/me/mfa/setup')->assertOk();

    $secret = $response->json('data.secret');
    expect($secret)->toMatch('/^[A-Z2-7]{32}$/')
        ->and($response->json('data.otpauth_uri'))->toStartWith('otpauth://totp/'.rawurlencode((string) config('app.name')).':ana.cruz?')
        ->and($response->json('data.otpauth_uri'))->toContain('secret='.$secret)
        ->and(app(MfaRepository::class)->get($user->id)?->isConfirmed())->toBeFalse();
});

it('confirms enrolment, returns ten recovery codes once and stores them hashed', function (): void {
    $user = $this->signInAs(['EMPLOYEE']);
    $secret = $this->postJson('/api/v1/me/mfa/setup')->json('data.secret');

    $response = $this->postJson('/api/v1/me/mfa/confirm', ['code' => Mfa::codeNow($secret)])->assertOk();

    $codes = $response->json('data.recovery_codes');
    $stored = DB::table('iam_recovery_codes')->where('user_id', $user->id)->pluck('code_hash')->all();
    expect($codes)->toHaveCount(10)
        ->and($stored)->toHaveCount(10)
        ->and(array_intersect($codes, $stored))->toBe([])
        ->and(app(MfaRepository::class)->isConfirmed($user->id))->toBeTrue()
        ->and(DB::table('aud_logs')->where('action', 'mfa.enrolled')->where('subject_ulid', $user->ulid)->count())->toBe(1)
        ->and(json_encode(DB::table('aud_logs')->get()))->not->toContain($codes[0])->not->toContain($secret);
});

it('rejects a wrong confirmation code', function (): void {
    $user = $this->signInAs(['EMPLOYEE']);
    $secret = $this->postJson('/api/v1/me/mfa/setup')->json('data.secret');

    $this->postJson('/api/v1/me/mfa/confirm', ['code' => Mfa::codeNow($secret, 5)])
        ->assertStatus(422)->assertJsonPath('code', 'AUTH_MFA_INVALID');
    expect(app(MfaRepository::class)->isConfirmed($user->id))->toBeFalse();
});

it('rejects confirm without a started enrolment', function (): void {
    $this->signInAs(['EMPLOYEE']);

    $this->postJson('/api/v1/me/mfa/confirm', ['code' => '123456'])
        ->assertStatus(422)->assertJsonPath('code', 'MFA_NOT_ENROLLED');
});

it('moves a forced enrolment to the next sign-in step', function (): void {
    $user = $this->makeUser(['HR']);
    $this->signInPending($user, SessionStage::MfaEnrollment);
    $secret = $this->postJson('/api/v1/me/mfa/setup')->json('data.secret');

    $this->postJson('/api/v1/me/mfa/confirm', ['code' => Mfa::codeNow($secret)])->assertOk();

    expect(session(SessionKeys::STAGE))->toBe(SessionStage::Complete->value);
});

it('refuses setup and confirm when MFA is already enrolled', function (): void {
    $user = $this->signInAs(['EMPLOYEE']);
    Mfa::enrol($user);

    $this->postJson('/api/v1/me/mfa/setup')->assertStatus(422)->assertJsonPath('code', 'MFA_ALREADY_ENROLLED');
    $this->postJson('/api/v1/me/mfa/confirm', ['code' => '123456'])->assertStatus(422)->assertJsonPath('code', 'MFA_ALREADY_ENROLLED');
});

it('needs a recent re-authentication to disable MFA', function (): void {
    $user = $this->signInAs(['EMPLOYEE']);
    Mfa::enrol($user);

    $this->deleteJson('/api/v1/me/mfa')->assertUnauthorized()->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('refuses to disable MFA when a role requires it', function (): void {
    $user = $this->signInAs(['HR']);
    Mfa::enrol($user);
    $this->satisfyReauth();

    $this->deleteJson('/api/v1/me/mfa')->assertStatus(422)->assertJsonPath('code', 'AUTH_MFA_REQUIRED');
    expect(app(MfaRepository::class)->isConfirmed($user->id))->toBeTrue();
});

it('disables MFA for a role that does not require it', function (): void {
    $user = $this->signInAs(['EMPLOYEE']);
    Mfa::enrol($user);
    app(MfaRepository::class)->replaceRecoveryCodes($user->id, ['AAAAA-BBBBB']);
    $this->satisfyReauth();

    $this->deleteJson('/api/v1/me/mfa')->assertNoContent();

    expect(app(MfaRepository::class)->get($user->id))->toBeNull()
        ->and(app(MfaRepository::class)->remainingRecoveryCodes($user->id))->toBe(0)
        ->and(DB::table('aud_logs')->where('action', 'mfa.disabled')->where('subject_ulid', $user->ulid)->count())->toBe(1);
});

it('answers MFA_NOT_ENROLLED when there is nothing to disable', function (): void {
    $this->signInAs(['EMPLOYEE']);
    $this->satisfyReauth();

    $this->deleteJson('/api/v1/me/mfa')->assertStatus(422)->assertJsonPath('code', 'MFA_NOT_ENROLLED');
});

it('regenerates recovery codes only after re-authentication and invalidates the old ones', function (): void {
    $user = $this->signInAs(['EMPLOYEE']);
    Mfa::enrol($user);
    app(MfaRepository::class)->replaceRecoveryCodes($user->id, ['AAAAA-BBBBB']);

    $this->postJson('/api/v1/me/mfa/recovery-codes')->assertUnauthorized()->assertJsonPath('code', 'REAUTH_REQUIRED');

    $this->satisfyReauth();
    $codes = $this->postJson('/api/v1/me/mfa/recovery-codes')->assertOk()->json('data.recovery_codes');

    expect($codes)->toHaveCount(10)
        ->and(app(MfaRepository::class)->useRecoveryCode($user->id, 'AAAAA-BBBBB'))->toBeFalse()
        ->and(app(MfaRepository::class)->useRecoveryCode($user->id, $codes[3]))->toBeTrue()
        ->and(DB::table('aud_logs')->where('action', 'mfa.recovery_codes_regenerated')->count())->toBe(1);
});

it('does not regenerate recovery codes without MFA', function (): void {
    $this->signInAs(['EMPLOYEE']);
    $this->satisfyReauth();

    $this->postJson('/api/v1/me/mfa/recovery-codes')->assertStatus(422)->assertJsonPath('code', 'MFA_NOT_ENROLLED');
});

it('bumps the user version when MFA is enrolled or turned off', function (): void {
    $user = $this->signInAs(['EMPLOYEE']);
    $secret = $this->postJson('/api/v1/me/mfa/setup')->json('data.secret');
    $this->postJson('/api/v1/me/mfa/confirm', ['code' => Mfa::codeNow($secret)])->assertOk();
    expect($user->refresh()->version)->toBe(2);

    $this->satisfyReauth();
    $this->deleteJson('/api/v1/me/mfa')->assertNoContent();
    expect($user->refresh()->version)->toBe(3);
});
