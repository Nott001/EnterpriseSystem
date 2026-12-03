<?php

declare(strict_types=1);

use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Application\Auth\PasswordResetService;
use Modules\Identity\Infrastructure\Mail\EmailChangedMail;
use Modules\Identity\Infrastructure\Mail\PasswordChangedMail;
use Modules\Identity\Infrastructure\Mail\PasswordResetMail;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

pest()->group('control:AUTH-06');

beforeEach(function (): void {
    $this->setUpAuth();
    Mail::fake();
    $this->user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz', 'email' => 'ana@example.test']);
});

function requestResetToken(object $test, string $email = 'ana@example.test'): string
{
    $test->send('POST', '/api/v1/auth/password/forgot', ['email' => $email])->assertStatus(202);
    $token = null;
    Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use (&$token): bool {
        $token = substr($mail->url, strlen('https://localhost/reset-password?token='));

        return true;
    });

    return (string) $token;
}

it('answers 202 and sends nothing for an unknown email', function (): void {
    $this->send('POST', '/api/v1/auth/password/forgot', ['email' => 'nobody@example.test'])->assertStatus(202)->assertNoContent(202);

    Mail::assertNothingSent();
    expect(DB::table('iam_password_resets')->count())->toBe(0)
        ->and($this->auditRows('password.reset_requested'))->toBe([]);
});

it('mails one link for a known email whatever its case and spacing, storing only the token hash', function (): void {
    config(['app.url' => 'https://localhost']);
    $this->send('POST', '/api/v1/auth/password/forgot', ['email' => ' ANA@Example.TEST '])->assertStatus(202);

    Mail::assertSent(PasswordResetMail::class, 1);
    Mail::assertSent(PasswordResetMail::class, fn (PasswordResetMail $m) => $m->hasTo('ana@example.test')
        && preg_match('#^https://localhost/reset-password\?token=[A-Za-z0-9_-]{43}$#', $m->url) === 1);
    $row = DB::table('iam_password_resets')->first();
    $token = '';
    Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $m) use (&$token): bool {
        $token = substr($m->url, -43);

        return true;
    });
    expect($row->token_hash)->toBe(hash('sha256', $token))
        ->and(substr((string) $row->expires_at, 0, 19))->toBe('2026-12-01 01:00:00')
        ->and($this->auditRows('password.reset_requested'))->toHaveCount(1)
        ->and(json_encode($this->auditRows('password.reset_requested')))->not->toContain($token);
});

it('resets the password, revokes every session, notifies and audits', function (): void {
    config(['app.url' => 'https://localhost']);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();
    $other = $this->sessionId;
    $this->sessionId = null;
    $token = requestResetToken($this);
    $this->user->forceFill(['failed_attempts' => 3])->save();

    $this->send('POST', '/api/v1/auth/password/reset', ['token' => $token, 'password' => 'a brand new long passphrase'])->assertNoContent();

    expect(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('id', $other)->exists())->toBeFalse()
        ->and($this->user->fresh()->failed_attempts)->toBe(0);
    Mail::assertSent(PasswordChangedMail::class, fn (PasswordChangedMail $m) => $m->hasTo('ana@example.test'));
    expect($this->auditRows('password.reset'))->toHaveCount(1);
    $this->sessionId = null;
    $this->login('ana.cruz', 'a brand new long passphrase')->assertOk();
});

it('refuses a used token', function (): void {
    config(['app.url' => 'https://localhost']);
    $token = requestResetToken($this);
    $this->send('POST', '/api/v1/auth/password/reset', ['token' => $token, 'password' => 'a brand new long passphrase'])->assertNoContent();

    $this->send('POST', '/api/v1/auth/password/reset', ['token' => $token, 'password' => 'another long passphrase'])
        ->assertStatus(422)->assertJsonPath('code', 'RESET_TOKEN_INVALID');
});

it('expires the token after 60 minutes', function (): void {
    config(['app.url' => 'https://localhost']);
    $token = requestResetToken($this);
    $this->clock->advance('+60 minutes');

    $this->send('POST', '/api/v1/auth/password/reset', ['token' => $token, 'password' => 'a brand new long passphrase'])
        ->assertStatus(422)->assertJsonPath('code', 'RESET_TOKEN_INVALID');
});

it('refuses a password that breaks the policy and keeps the token usable', function (): void {
    config(['app.url' => 'https://localhost']);
    $token = requestResetToken($this);

    $this->send('POST', '/api/v1/auth/password/reset', ['token' => $token, 'password' => 'ana.cruz is my password'])
        ->assertStatus(422)->assertJsonPath('code', 'PASSWORD_POLICY')
        ->assertJsonPath('errors.password', ["Don't use your name, username or email in your password."]);
    $this->send('POST', '/api/v1/auth/password/reset', ['token' => $token, 'password' => 'short'])
        ->assertStatus(422)->assertJsonPath('errors.password', ['Use at least 12 characters.']);

    $this->send('POST', '/api/v1/auth/password/reset', ['token' => $token, 'password' => 'a brand new long passphrase'])->assertNoContent();
});

it('refuses an unknown token', function (): void {
    $this->send('POST', '/api/v1/auth/password/reset', ['token' => 'not-a-real-token', 'password' => 'a brand new long passphrase'])
        ->assertStatus(422)->assertJsonPath('code', 'RESET_TOKEN_INVALID');
});

it('renders both mails as HTML without inline styles and as plain text', function (): void {
    $reset = new PasswordResetMail('https://localhost/reset-password?token=abc_DEF-123', 60);
    $html = $reset->render();
    expect($html)->toContain('https://localhost/reset-password?token=abc_DEF-123')->toContain('60 minutes')
        ->not->toContain('style=')->not->toContain('<style');
    $reset->assertSeeInText('https://localhost/reset-password?token=abc_DEF-123');

    $changed = new PasswordChangedMail;
    expect($changed->render())->toContain('every session was signed out')->not->toContain('style=');
    $changed->assertSeeInText('every session was signed out');

    $email = new EmailChangedMail;
    expect($email->render())->toContain('changed the email address')->not->toContain('style=')->not->toContain('@');
    $email->assertSeeInText('changed the email address');
});

// Spec 05 security review, finding 5: many addresses could flood one inbox with reset mails.
it('mails at most three reset links an hour per account and still answers 202', function (): void {
    for ($i = 0; $i < 5; $i++) {
        $this->send('POST', '/api/v1/auth/password/forgot', ['email' => 'ana@example.test'])->assertStatus(202);
    }
    Mail::assertSent(PasswordResetMail::class, 3);

    $this->clock->advance('+61 minutes');
    $this->send('POST', '/api/v1/auth/password/forgot', ['email' => 'ana@example.test'])->assertStatus(202);
    Mail::assertSent(PasswordResetMail::class, 4);
});

it('does not cap reset links an administrator sends', function (): void {
    $service = app(PasswordResetService::class);
    for ($i = 0; $i < 4; $i++) {
        $this->send('POST', '/api/v1/auth/password/forgot', ['email' => 'ana@example.test']);
    }
    $service->send($this->user);
    app(DeferredCallbackCollection::class)->invoke();

    Mail::assertSent(PasswordResetMail::class, 4);
});
