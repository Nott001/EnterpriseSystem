<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Settings\Contracts\SettingsReader;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('generates a year of periods once, with the weekend rule, and lists them', function (): void {
    $this->signInAs(['PAYROLL_OFFICER']);

    $this->postJson('/api/v1/payroll/periods', ['year' => 2026, 'payroll_group' => 'SEMI_MONTHLY'])->assertCreated()
        ->assertJsonCount(24, 'data')->assertJsonPath('meta.created', 24)
        ->assertJsonPath('data.20.code', '2026-11-A')->assertJsonPath('data.20.pay_date', '2026-11-13')
        ->assertJsonPath('data.20.run', null);
    $this->postJson('/api/v1/payroll/periods', ['year' => 2026, 'payroll_group' => 'SEMI_MONTHLY'])->assertOk()
        ->assertJsonPath('meta.created', 0)->assertJsonCount(24, 'data');
    $this->postJson('/api/v1/payroll/periods', ['year' => 2026, 'payroll_group' => 'MONTHLY'])->assertCreated()
        ->assertJsonPath('data.10.code', '2026-11')->assertJsonPath('data.10.cutoff_index', 1);

    $this->getJson('/api/v1/payroll/periods?filter[payroll_group]=MONTHLY&filter[year]=2026')->assertOk()->assertJsonCount(12, 'data');
    $this->getJson('/api/v1/payroll/periods?filter[year]=2026')->assertOk()->assertJsonCount(36, 'data');
    $this->getJson('/api/v1/payroll/periods?filter[payroll_group]=WEEKLY')->assertStatus(400);
    expect(DB::table('aud_logs')->where('action', 'pay_period.generated')->count())->toBe(2);
});

it('keeps weekend pay dates when the setting says so', function (): void {
    app()->instance(SettingsReader::class, new class implements SettingsReader
    {
        public function get(string $group, string $key): mixed
        {
            return $key === 'weekend_pay_date' ? 'keep' : null;
        }
    });
    $this->signInAs(['PAYROLL_OFFICER']);

    $this->postJson('/api/v1/payroll/periods', ['year' => 2026, 'payroll_group' => 'SEMI_MONTHLY'])->assertCreated()
        ->assertJsonPath('data.20.pay_date', '2026-11-15');
});

it('validates the request and needs payroll.prepare', function (): void {
    $this->signInAs(['PAYROLL_OFFICER']);
    $this->postJson('/api/v1/payroll/periods', ['year' => 1999, 'payroll_group' => 'WEEKLY'])->assertStatus(422)
        ->assertJsonValidationErrors(['year', 'payroll_group']);
});

it('refuses periods to roles without payroll.prepare', function (string $role): void {
    $this->signInAs([$role]);
    $this->getJson('/api/v1/payroll/periods')->assertForbidden();
    $this->postJson('/api/v1/payroll/periods', ['year' => 2026, 'payroll_group' => 'MONTHLY'])->assertForbidden();
})->with(['PAYROLL_APPROVER', 'HR', 'EMPLOYEE']);
