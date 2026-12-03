<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Identity\Tests\Feature\Account\Support\SessionRows;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:AUTH-02');

const CHANGE_PASSWORD_NEW = 'violet kettle drifting north';

beforeEach(fn () => config(['session.driver' => 'database']));

it('rejects a wrong current password with a field error', function (): void {
    $this->signInAs(['EMPLOYEE']);

    $this->postJson('/api/v1/me/password', ['current_password' => 'not my password at all', 'password' => CHANGE_PASSWORD_NEW])
        ->assertStatus(422)
        ->assertJsonPath('errors.current_password.0', 'Your current password is wrong.');
});

it('rejects a password that breaks the policy', function (string $password, string $message): void {
    $this->signInAs(['EMPLOYEE'], ['username' => 'ana.cruz', 'display_name' => 'Ana Cruz']);

    $this->postJson('/api/v1/me/password', ['current_password' => $this::TEST_PASSWORD, 'password' => $password])
        ->assertStatus(422)
        ->assertJsonPath('code', 'PASSWORD_POLICY')
        ->assertJsonPath('errors.password.0', $message);
})->with([
    'too short' => ['short pass', 'Use at least 12 characters.'],
    'personal' => ['my ana.cruz password', "Don't use your name, username or email in your password."],
]);

it('requires both fields and allows nothing else', function (): void {
    $this->signInAs(['EMPLOYEE']);

    $this->postJson('/api/v1/me/password', ['password' => CHANGE_PASSWORD_NEW, 'extra' => 1])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['current_password', 'extra']);
});

it('changes the password, keeps and regenerates the current session and ends the others', function (): void {
    $user = $this->signInAs(['EMPLOYEE'], ['must_change_password' => true]);
    $current = SessionRows::signedIn($user);
    $other = SessionRows::signedIn($user, '192.0.2.20', 'Safari');

    $this->withCredentials()->withCookie(config('session.cookie'), $current)
        ->postJson('/api/v1/me/password', ['current_password' => $this::TEST_PASSWORD, 'password' => CHANGE_PASSWORD_NEW])
        ->assertNoContent();

    $user->refresh();
    $ids = SessionRows::idsOf($user);
    expect(Hash::check(CHANGE_PASSWORD_NEW, $user->password_hash))->toBeTrue()
        ->and($user->must_change_password)->toBeFalse()
        ->and($ids)->toHaveCount(1)
        ->and($ids[0])->not->toBe($current)->not->toBe($other)
        ->and(DB::table('aud_logs')->where('action', 'password.changed')->where('subject_ulid', $user->ulid)->count())->toBe(1)
        ->and(json_encode(DB::table('aud_logs')->where('action', 'password.changed')->first()))->not->toContain(CHANGE_PASSWORD_NEW);
});

it('moves a forced change to the next sign-in step', function (array $roles, SessionStage $next): void {
    $user = $this->makeUser($roles, ['must_change_password' => true]);
    $this->signInPending($user, SessionStage::PasswordChange);

    $this->postJson('/api/v1/me/password', ['current_password' => $this::TEST_PASSWORD, 'password' => CHANGE_PASSWORD_NEW])
        ->assertNoContent();

    expect(session(SessionKeys::STAGE))->toBe($next->value);
})->with([
    'no MFA needed' => [['EMPLOYEE'], SessionStage::Complete],
    'role requires MFA' => [['HR'], SessionStage::MfaEnrollment],
]);

it('needs self.profile', function (): void {
    $this->postJson('/api/v1/me/password', ['current_password' => 'x', 'password' => CHANGE_PASSWORD_NEW])->assertUnauthorized();
});
