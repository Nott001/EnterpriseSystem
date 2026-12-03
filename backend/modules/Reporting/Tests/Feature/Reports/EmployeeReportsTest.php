<?php

declare(strict_types=1);

use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

// Spec 11 §3.1 and §6: the Employee List and Headcount reports (reports.employees).

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-11-19T17:00:00Z'))); // 20 Nov in Manila
    $this->ana = EmployeeFixtures::employee(['date_hired' => '2025-01-06']);
    $this->jose = EmployeeFixtures::employee(['first_name' => 'Jose', 'surname' => 'Reyes', 'sss' => null, 'tin' => null, 'date_hired' => '2026-11-20']);
});

it('lists employees with directory fields, totals and linked-account flags, never pay or government data', function (): void {
    $this->signInAs(['HR']);
    $response = $this->getJson('/api/v1/reports/employees/list?sort=surname')->assertOk()
        ->assertJsonPath('meta.totals.count', 2)
        ->assertJsonPath('meta.page.total', 2)
        ->assertJsonMissingPath('meta.range');
    $rows = $response->json('data');
    expect(array_column($rows, 'id'))->toContain($this->ana->ulid, $this->jose->ulid)
        ->and($rows[0])->toHaveKeys(['employee_no', 'display_name', 'department', 'position', 'status', 'employment_status', 'date_hired', 'account_linked'])
        ->and($rows[0])->not->toHaveKeys(['sss', 'tin', 'basic_rate_centavos', 'birth_date']);
    $this->getJson('/api/v1/reports/employees/list?filter[gov_id]=123')->assertStatus(400);
});

it('reports headcount by department with a daily series', function (): void {
    $this->signInAs(['AUDITOR']);
    $this->getJson('/api/v1/reports/employees/headcount?filter[preset]=today')->assertOk()
        ->assertJsonPath('meta.range.from', '2026-11-20')
        ->assertJsonPath('meta.totals.headcount_end', 2)
        ->assertJsonPath('meta.totals.hires', 1)
        ->assertJsonPath('meta.series.0', ['date' => '2026-11-20', 'headcount' => 2])
        ->assertJsonPath('data.0.department', 'Operations');
    $this->getJson('/api/v1/reports/employees/headcount?filter[from]=2026-11-10&filter[to]=2026-11-01')->assertStatus(422)
        ->assertJsonPath('code', 'INVALID_DATE_RANGE');
});

it('is closed to roles without reports.employees', function (): void {
    $this->signInAs(['CASHIER']);
    $this->getJson('/api/v1/reports/employees/list')->assertForbidden();
    $this->getJson('/api/v1/reports/employees/headcount')->assertForbidden();
});
