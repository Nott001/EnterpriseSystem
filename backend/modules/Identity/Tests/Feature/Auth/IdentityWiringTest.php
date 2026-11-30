<?php

declare(strict_types=1);

use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Modules\Identity\Application\Auth\PasswordResetService;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Identity\Infrastructure\Mail\PasswordChangedMail;
use Modules\Identity\Infrastructure\Mail\PasswordResetMail;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

// Spec 05 merge: the seams between the authentication backend (A) and account/user administration (B).
uses(SignsIn::class, DrivesAuth::class);

beforeEach(function (): void {
    $this->setUpAuth();
    Mail::fake();
});

it('sends the reset mail only after the response, so a known email answers as fast as an unknown one (AUTH-03)', function (): void {
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz', 'email' => 'ana@example.test']);

    app(PasswordResetService::class)->requestReset('ana@example.test');
    Mail::assertNothingSent();

    app(DeferredCallbackCollection::class)->invoke();
    Mail::assertSent(PasswordResetMail::class, 1);
});

it('lets an administrator send a real reset link when creating a user', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $this->satisfyReauth();

    $this->postJson('/api/v1/users', [
        'username' => 'ben.reyes', 'display_name' => 'Ben Reyes', 'email' => 'ben@example.test',
        'roles' => ['EMPLOYEE'], 'status' => 'active', 'must_change_password' => true, 'initial_password' => 'reset_link',
    ])->assertStatus(201);

    Mail::assertSent(PasswordResetMail::class, fn (PasswordResetMail $m) => $m->hasTo('ben@example.test'));
});

it('notifies the user when they change their own password (AUTH-06)', function (): void {
    $user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz', 'email' => 'ana@example.test']);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();

    $this->send('POST', '/api/v1/me/password', [
        'current_password' => self::TEST_PASSWORD, 'password' => 'violet kettle drifting north',
    ])->assertNoContent();

    Mail::assertSent(PasswordChangedMail::class, fn (PasswordChangedMail $m) => $m->hasTo('ana@example.test'));
});

it('throttles current-password guesses on /me/password like step-up', function (): void {
    expect(Route::getRoutes()->match(request()->create('/api/v1/me/password', 'POST'))->gatherMiddleware())
        ->toContain('throttle:mfa');
});

it('walks a forced password change through to MFA enrolment and then to a full sign-in', function (): void {
    $this->makeUser(['HR'], ['username' => 'hr.one', 'must_change_password' => true]);

    $this->login('hr.one', self::TEST_PASSWORD)->assertOk()->assertJsonPath('data.status', 'password_change_required');
    $this->send('POST', '/api/v1/me/password', [
        'current_password' => self::TEST_PASSWORD, 'password' => 'violet kettle drifting north',
    ])->assertNoContent();
    expect($this->sessionValue('auth.stage'))->toBe(SessionStage::MfaEnrollment->value);

    $this->send('GET', '/api/v1/users')->assertStatus(403)->assertJsonPath('code', 'AUTH_MFA_REQUIRED');
});

it('asks for MFA enrolment at the next sign-in after an administrator resets MFA', function (): void {
    $target = $this->makeUser(['HR'], ['username' => 'hr.two']);
    $this->enrollMfa($target);
    $admin = $this->makeUser(['SUPER_ADMIN', 'IT_ADMIN']);
    $this->signInExisting($admin);
    $this->satisfyReauth();

    $this->postJson("/api/v1/users/{$target->ulid}/reset-mfa", ['reason' => 'Lost phone, verified in person.'])->assertOk();

    $this->app->make('auth')->forgetGuards();
    $this->login('hr.two', self::TEST_PASSWORD)->assertOk()->assertJsonPath('data.status', 'mfa_enrollment_required');
});
