<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

pest()->group('control:SESS-03');

beforeEach(fn () => $this->setUpAuth());

function storeSessionSetting(string $key, int $value): void
{
    DB::table('sys_settings')->updateOrInsert(
        ['group' => 'security', 'key' => $key],
        ['value' => (string) $value, 'version' => 1, 'updated_at' => '2026-11-30 00:00:00.000000'],
    );
}

it('expires a session idle for 15 minutes and 1 second and deletes its row', function (): void {
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();
    $id = $this->sessionId;

    $this->clock->advance('+15 minutes');
    $this->send('GET', '/api/v1/auth/me')->assertOk();
    $this->clock->advance('+15 minutes +1 second');

    $this->send('GET', '/api/v1/auth/me')->assertStatus(401)->assertJsonPath('code', 'SESSION_EXPIRED');
    expect(DB::table('sessions')->where('id', $id)->exists())->toBeFalse();
    $this->send('GET', '/api/v1/auth/me')->assertStatus(401)->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('gives a Cashier the cashier idle timeout', function (): void {
    storeSessionSetting('cashier_idle_minutes', 30);
    $this->makeUser(['CASHIER'], ['username' => 'cashier.one']);
    $this->makeUser(['EMPLOYEE'], ['username' => 'staff.one']);

    $this->login('cashier.one', self::TEST_PASSWORD)->assertOk();
    $this->clock->advance('+20 minutes');
    $this->send('GET', '/api/v1/auth/me')->assertOk();

    $this->sessionId = null;
    $this->login('staff.one', self::TEST_PASSWORD)->assertOk();
    $this->clock->advance('+20 minutes');
    $this->send('GET', '/api/v1/auth/me')->assertStatus(401)->assertJsonPath('code', 'SESSION_EXPIRED');
});

it('ends a session after 12 hours and 1 second even with constant activity', function (): void {
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();

    for ($i = 0; $i < 72; $i++) {
        $this->clock->advance('+10 minutes');
        $this->send('GET', '/api/v1/auth/me')->assertOk();
    }
    $this->clock->advance('+1 second');

    $this->send('GET', '/api/v1/auth/me')->assertStatus(401)->assertJsonPath('code', 'SESSION_EXPIRED');
});

it('expires a pending MFA sign-in too', function (): void {
    $user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->enrollMfa($user);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertJsonPath('data.status', 'mfa_required');
    $this->clock->advance('+16 minutes');

    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $this->totpNow()])->assertStatus(401)->assertJsonPath('code', 'SESSION_EXPIRED');
});

it('makes the old cookie useless after logout', function (): void {
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();
    $old = $this->sessionId;

    $this->send('POST', '/api/v1/auth/logout')->assertNoContent();

    expect(DB::table('sessions')->where('id', $old)->exists())->toBeFalse();
    $this->sessionId = $old;
    $this->send('GET', '/api/v1/auth/me')->assertStatus(401);
    expect($this->auditRows('auth.logout'))->toHaveCount(1);
});
