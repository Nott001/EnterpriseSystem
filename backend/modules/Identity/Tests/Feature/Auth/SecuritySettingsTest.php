<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

// Spec 06 §2 "Security policy" and ADR 026 items 4, 5 and 11: Identity follows the security settings.

uses(SignsIn::class, DrivesAuth::class);

beforeEach(fn () => $this->setUpAuth());

function storeSecuritySetting(string $group, string $key, mixed $value): void
{
    DB::table('sys_settings')->updateOrInsert(
        ['group' => $group, 'key' => $key],
        ['value' => json_encode($value), 'version' => 1, 'updated_at' => '2026-11-30 00:00:00.000000'],
    );
}

it('expires a session idle for 10 minutes and 1 second once security.idle_minutes is 10 (acceptance 4)', function (): void {
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();

    storeSecuritySetting('security', 'idle_minutes', 10);
    $this->clock->advance('+10 minutes +1 second');

    $this->send('GET', '/api/v1/auth/me')->assertStatus(401)->assertJsonPath('code', 'SESSION_EXPIRED');
});

it('locks after three failures when security.lockout_threshold is 3', function (): void {
    storeSecuritySetting('security', 'lockout_threshold', 3);
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);

    $this->login('ana.cruz', 'wrong password one')->assertStatus(401);
    $this->login('ana.cruz', 'wrong password two')->assertStatus(401);
    $this->login('ana.cruz', 'wrong password three')->assertStatus(401);

    $this->login('ana.cruz', self::TEST_PASSWORD)->assertStatus(423)->assertJsonPath('code', 'AUTH_LOCKED');
});

it('rejects a password shorter than security.password_min_length', function (): void {
    storeSecuritySetting('security', 'password_min_length', 16);
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();

    $this->send('POST', '/api/v1/me/password', ['current_password' => self::TEST_PASSWORD, 'password' => 'quiet blue rain'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'PASSWORD_POLICY')
        ->assertJsonPath('errors.password.0', 'Use at least 16 characters.');
});

it('requires MFA for a Cashier once CASHIER is in security.mfa_extra_roles', function (): void {
    storeSecuritySetting('security', 'mfa_extra_roles', ['CASHIER']);
    $this->makeUser(['CASHIER'], ['username' => 'cashier.one', 'must_change_password' => false]);

    $this->login('cashier.one', self::TEST_PASSWORD)->assertOk()->assertJsonPath('data.status', 'mfa_enrollment_required');
});

it('does not require MFA for a Cashier by default', function (): void {
    $this->makeUser(['CASHIER'], ['username' => 'cashier.one', 'must_change_password' => false]);

    $this->login('cashier.one', self::TEST_PASSWORD)->assertOk()->assertJsonPath('data.status', 'ok');
});

it('returns the regional settings and the environment on /auth/me (ADR 026 item 11)', function (): void {
    storeSecuritySetting('regional', 'date_format', 'DD/MM/YYYY');
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();

    $this->send('GET', '/api/v1/auth/me')->assertOk()
        ->assertJsonPath('data.regional', ['timezone' => 'Asia/Manila', 'date_format' => 'DD/MM/YYYY', 'currency_display' => 'symbol'])
        ->assertJsonPath('data.environment', 'TESTING');
});
