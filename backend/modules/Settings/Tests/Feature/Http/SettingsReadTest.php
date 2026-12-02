<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Settings\Tests\Feature\Http\Support;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('describes the core groups, the pos group and the payroll group with their bounds', function (): void {
    $this->signInAs(['AUDITOR']);

    $response = $this->getJson('/api/v1/settings/schema')->assertOk();

    expect(array_column($response->json('data.groups'), 'group'))->toBe(['company', 'regional', 'security', 'privacy', 'pos', 'payroll']);
    $payroll = collect($response->json('data.groups'))->firstWhere('group', 'payroll');
    expect(array_column($payroll['keys'], 'key'))->toBe([
        'other_deduction_label_1', 'other_deduction_label_2', 'other_deduction_label_3', 'other_deduction_label_4', 'weekend_pay_date',
    ])->and(collect($payroll['keys'])->firstWhere('key', 'weekend_pay_date'))->toMatchArray([
        'type' => 'enum', 'allowed' => ['previous_business_day', 'keep'], 'default' => 'previous_business_day',
    ]);
    $security = collect($response->json('data.groups'))->firstWhere('group', 'security');
    expect(collect($security['keys'])->firstWhere('key', 'idle_minutes'))->toBe([
        'key' => 'idle_minutes', 'type' => 'int', 'min' => 5, 'max' => 30, 'allowed' => null, 'default' => 15, 'read_only' => false,
    ]);
    expect(collect($security['keys'])->firstWhere('key', 'mfa_extra_roles'))->toMatchArray([
        'type' => 'json', 'allowed' => ['SUPERVISOR', 'CASHIER', 'EMPLOYEE'], 'default' => [],
    ]);
    $company = collect($response->json('data.groups'))->firstWhere('group', 'company');
    expect(collect($company['keys'])->firstWhere('key', 'logo_key')['read_only'])->toBeTrue();
    expect($response->json('data'))->not->toHaveKey('locked_mfa_roles');
});

it('reads a group with defaults, stored values and an ETag', function (): void {
    $this->signInAs(['AUDITOR']);
    DB::table('sys_settings')->insert([
        'group' => 'security', 'key' => 'idle_minutes', 'value' => '20', 'version' => 3, 'updated_at' => '2026-11-30 00:00:00.000000',
    ]);
    $etag = Support::etag('security');

    $this->getJson('/api/v1/settings/security')
        ->assertOk()
        ->assertHeader('ETag', $etag)
        ->assertJsonPath('meta.etag', $etag)
        ->assertJsonPath('data.group', 'security')
        ->assertJsonPath('data.values.idle_minutes', 20)
        ->assertJsonPath('data.values.lockout_threshold', 5)
        ->assertJsonPath('data.values.mfa_extra_roles', []);
});

it('returns 404 SETTINGS_GROUP_UNKNOWN for /settings/nope', function (): void {
    $this->signInAs(['ADMIN']);

    $this->getJson('/api/v1/settings/nope')->assertNotFound()->assertJsonPath('code', 'SETTINGS_GROUP_UNKNOWN');
    $this->satisfyReauth();
    $this->withHeader('If-Match', '"x"')->patchJson('/api/v1/settings/nope', ['values' => ['a' => 1]])
        ->assertNotFound()->assertJsonPath('code', 'SETTINGS_GROUP_UNKNOWN');
});

it('needs settings.read to read settings', function (): void {
    $this->signInAs(['CASHIER']);

    $this->getJson('/api/v1/settings/schema')->assertForbidden();
    $this->getJson('/api/v1/settings/company')->assertForbidden();
});

it('needs a sign-in to read settings', function (): void {
    $this->getJson('/api/v1/settings/company')->assertUnauthorized();
});
