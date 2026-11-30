<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

beforeEach(function (): void {
    $this->setUpAuth();
    Route::middleware(['api.v1', 'authenticated', 'reauth'])->prefix('api/v1')
        ->post('/_test/sensitive', fn () => response()->noContent());
    $this->user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();
});

it('requires a recent step-up on reauth routes', function (): void {
    $this->send('POST', '/api/v1/_test/sensitive')->assertStatus(401)->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('grants step-up for 10 minutes with the password', function (): void {
    $this->send('POST', '/api/v1/auth/reauth', ['password' => self::TEST_PASSWORD])
        ->assertOk()->assertExactJson(['data' => ['reauth_until' => '2026-12-01T00:10:00Z']]);
    $this->send('POST', '/api/v1/_test/sensitive')->assertNoContent();
    $this->send('GET', '/api/v1/auth/me')->assertJsonPath('data.session.reauth_until', '2026-12-01T00:10:00Z');

    $this->clock->advance('+601 seconds');
    $this->send('POST', '/api/v1/_test/sensitive')->assertStatus(401)->assertJsonPath('code', 'REAUTH_REQUIRED');
    $rows = $this->auditRows('auth.reauth');
    expect($rows)->toHaveCount(1)->and($rows[0]->outcome)->toBe('success')->and($rows[0]->actor_user_ulid)->toBe($this->user->ulid);
});

it('rejects a wrong password with 401 and audits it', function (): void {
    $this->send('POST', '/api/v1/auth/reauth', ['password' => 'not my password'])
        ->assertStatus(401)->assertJsonPath('code', 'AUTH_INVALID_CREDENTIALS');

    $rows = $this->auditRows('auth.reauth');
    expect($rows)->toHaveCount(1)->and($rows[0]->outcome)->toBe('failed');
    $this->send('POST', '/api/v1/_test/sensitive')->assertStatus(401)->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('accepts a TOTP code once per time step', function (): void {
    $this->enrollMfa($this->user);
    $code = $this->totpNow();

    $this->send('POST', '/api/v1/auth/reauth', ['code' => $code])->assertOk();
    $this->send('POST', '/api/v1/auth/reauth', ['code' => $code])->assertStatus(401)->assertJsonPath('code', 'AUTH_MFA_INVALID');
});

it('does not accept a recovery code for step-up', function (): void {
    $this->enrollMfa($this->user);
    app(MfaRepository::class)->replaceRecoveryCodes($this->user->id, ['ABCDE-FGHJK']);

    $this->send('POST', '/api/v1/auth/reauth', ['code' => 'ABCDE-FGHJK'])->assertStatus(401);
});

it('needs exactly one of password or code', function (): void {
    $this->send('POST', '/api/v1/auth/reauth', [])->assertStatus(422);
    $this->send('POST', '/api/v1/auth/reauth', ['password' => self::TEST_PASSWORD, 'code' => '123456'])->assertStatus(422);
});

it('answers 401 when signed out', function (): void {
    $this->send('POST', '/api/v1/auth/logout')->assertNoContent();
    $this->send('POST', '/api/v1/auth/reauth', ['password' => self::TEST_PASSWORD])->assertStatus(401);
});
