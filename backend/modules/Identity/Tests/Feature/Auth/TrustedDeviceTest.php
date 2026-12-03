<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Http\Auth\AuthController;
use Modules\Identity\Infrastructure\Persistence\SessionRepository;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

pest()->group('control:AUTH-05');

beforeEach(function (): void {
    $this->setUpAuth();
    $this->user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->enrollMfa($this->user);
    // Signs in with a code and "remember this device"; returns the cookie's plain token.
    $this->remember = function (): string {
        $this->login('ana.cruz', self::TEST_PASSWORD)->assertJsonPath('data.status', 'mfa_required');
        $response = $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $this->totpNow(), 'remember_device' => true])->assertOk();
        $cookie = $response->getCookie(AuthController::DEVICE_COOKIE);
        expect($cookie)->not->toBeNull()
            ->and($cookie->isHttpOnly())->toBeTrue()
            ->and($cookie->isSecure())->toBeTrue()
            ->and($cookie->getSameSite())->toBe('strict')
            ->and($cookie->getExpiresTime())->toBeGreaterThan(time() + 29 * 86400);

        return (string) $cookie->getValue();
    };
});

it('sets no device cookie unless the user asks', function (): void {
    $this->login('ana.cruz', self::TEST_PASSWORD);
    $response = $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $this->totpNow()])->assertOk();

    expect($response->getCookie(AuthController::DEVICE_COOKIE))->toBeNull()
        ->and(DB::table('iam_trusted_devices')->count())->toBe(0);
});

it('skips the code step on a remembered device, and stores only the token hash', function (): void {
    $token = ($this->remember)();
    expect(DB::table('iam_trusted_devices')->where('user_id', $this->user->id)->value('token_hash'))->toBe(hash('sha256', $token));

    $this->send('POST', '/api/v1/auth/logout')->assertNoContent();
    $this->withCookie(AuthController::DEVICE_COOKIE, $token);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertJsonPath('data.status', 'ok');
    $this->send('GET', '/api/v1/auth/me')->assertOk();
    expect($this->auditRows('auth.device_trusted'))->toHaveCount(1)
        ->and($this->auditRows('auth.mfa_trusted_device'))->toHaveCount(1);
});

it('still needs the password on a remembered device', function (): void {
    $token = ($this->remember)();
    $this->send('POST', '/api/v1/auth/logout');
    $this->withCookie(AuthController::DEVICE_COOKIE, $token);

    $this->login('ana.cruz', 'wrong-password-123')->assertStatus(401);
});

it('asks for the code again after the 30 days', function (): void {
    $token = ($this->remember)();
    $this->send('POST', '/api/v1/auth/logout');
    $this->clock->advance('+31 days');
    $this->withCookie(AuthController::DEVICE_COOKIE, $token);

    $this->login('ana.cruz', self::TEST_PASSWORD)->assertJsonPath('data.status', 'mfa_required');
});

it("does not let one user's device token skip another user's code", function (): void {
    $token = ($this->remember)();
    $this->send('POST', '/api/v1/auth/logout');
    $other = $this->makeUser(['EMPLOYEE'], ['username' => 'ben.reyes']);
    $this->enrollMfa($other);
    $this->withCookie(AuthController::DEVICE_COOKIE, $token);

    $this->login('ben.reyes', self::TEST_PASSWORD)->assertJsonPath('data.status', 'mfa_required');
});

it('revokes remembered devices when every session ends (password change, reset, disable, MFA reset)', function (): void {
    $token = ($this->remember)();
    $this->send('POST', '/api/v1/auth/logout');
    app(SessionRepository::class)->deleteAllForUser($this->user->id);
    $this->withCookie(AuthController::DEVICE_COOKIE, $token);

    $this->login('ana.cruz', self::TEST_PASSWORD)->assertJsonPath('data.status', 'mfa_required');
    expect(DB::table('iam_trusted_devices')->count())->toBe(0);
});
