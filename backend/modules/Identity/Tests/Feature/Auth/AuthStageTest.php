<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Tests\Support\SignsIn;

uses(SignsIn::class);

beforeEach(function (): void {
    // Stand-ins for the My Account routes (Task 5) so the allow-list can be exercised here.
    Route::middleware(['api.v1', 'authenticated'])->prefix('api/v1')->group(function (): void {
        Route::post('/me/password', fn () => response()->noContent());
        Route::post('/me/mfa/setup', fn () => response()->noContent());
        Route::post('/me/mfa/confirm', fn () => response()->noContent());
        Route::get('/me/sessions', fn () => response()->noContent());
        Route::get('/users', fn () => response()->noContent())->middleware('permission:users.read');
    });
});

it('limits a password-change session to its step', function (): void {
    $user = $this->makeUser(['SUPER_ADMIN'], ['must_change_password' => true]);
    $this->signInPending($user, SessionStage::PasswordChange);

    $this->getJson('/api/v1/users')->assertStatus(403)->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    $this->getJson('/api/v1/me/sessions')->assertStatus(403)->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    $this->postJson('/api/v1/me/mfa/setup')->assertStatus(403)->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.session.stage', 'password_change');
    $this->postJson('/api/v1/me/password')->assertNoContent();
    $this->postJson('/api/v1/auth/reauth', ['password' => 'wrong password here'])->assertStatus(401);
});

it('limits an MFA-enrolment session to its step', function (): void {
    $user = $this->makeUser(['HR']);
    $this->signInPending($user, SessionStage::MfaEnrollment);

    foreach ([['GET', '/api/v1/users'], ['GET', '/api/v1/me/sessions'], ['POST', '/api/v1/me/password'], ['POST', '/api/v1/auth/reauth']] as [$method, $uri]) {
        $this->json($method, $uri, $method === 'POST' ? ['password' => self::TEST_PASSWORD] : [])
            ->assertStatus(403)->assertJsonPath('code', 'AUTH_MFA_REQUIRED');
    }
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.session.stage', 'mfa_enrollment');
    $this->postJson('/api/v1/me/mfa/setup')->assertNoContent();
    $this->postJson('/api/v1/me/mfa/confirm')->assertNoContent();
    $this->postJson('/api/v1/auth/logout')->assertNoContent();
});

it('leaves a complete session alone', function (): void {
    $this->signInAs(['SUPER_ADMIN']);

    $this->getJson('/api/v1/users')->assertNoContent();
    $this->getJson('/api/v1/me/sessions')->assertNoContent();
});
