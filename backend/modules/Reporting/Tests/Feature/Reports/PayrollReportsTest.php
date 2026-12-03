<?php

declare(strict_types=1);

use Modules\Payroll\Contracts\PayrollReader;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

// Spec 11 §3.2 and §6 (reports.payroll), ADR 035 items 9 and 11.

beforeEach(function (): void {
    $this->signInAs(['PAYROLL_OFFICER']);
    $this->run = $this->submittedRun();
    $this->approveAndRelease($this->run['id'], $this->makeUser(['PAYROLL_APPROVER']));
    $this->released = app(PayrollReader::class)->run($this->run['id']);
    $this->month = substr((string) $this->released?->payDate, 0, 7);
    $this->year = substr((string) $this->released?->payDate, 0, 4);
    $this->flushSession();
});

it('gives the register with hours and totals equal to the run\'s', function (): void {
    $this->signInAs(['AUDITOR']);
    $body = $this->getJson("/api/v1/reports/payroll/register?run_id={$this->run['id']}")->assertOk()->json();
    expect($body['data'])->toHaveCount(1)
        ->and($body['data'][0]['employee_id'])->toBe($this->payrollAna->ulid)
        ->and($body['data'][0]['basic_hours_x100'])->toBeGreaterThan(0)
        ->and($body['meta']['totals']['gross_centavos'])->toBe($this->released->grossCentavos)
        ->and($body['meta']['totals']['net_centavos'])->toBe($this->released->netCentavos);

    $this->getJson("/api/v1/reports/payroll/register?run_id={$this->run['id']}&filter[department]=Nowhere")->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/reports/payroll/register')->assertStatus(400);
    $this->getJson('/api/v1/reports/payroll/register?run_id=01KB0PN0000000000000000999')->assertNotFound()->assertJsonPath('code', 'PAY_RUN_NOT_FOUND');
});

it('totals the remittances as the payroll module does, with government IDs masked even for read_sensitive holders', function (): void {
    $this->signInAs(['SUPER_ADMIN']);
    $remit = app(PayrollReader::class)->remittance("{$this->month}-01", (new DateTimeImmutable("{$this->month}-01"))->format('Y-m-t'));
    $body = $this->getJson("/api/v1/reports/payroll/remittances?month={$this->month}")->assertOk()->json();

    expect($body['meta']['totals'])->toMatchArray([
        'entries' => $remit->entries, 'gross_centavos' => $remit->grossCentavos, 'sss_centavos' => $remit->sssCentavos,
        'philhealth_centavos' => $remit->philhealthCentavos, 'pagibig_centavos' => $remit->pagibigCentavos, 'tax_centavos' => $remit->taxCentavos,
    ]);
    $ids = $body['data'][0]['government_ids'];
    expect(json_encode($body, JSON_UNESCAPED_UNICODE))->not->toContain('123-456-789')
        ->and(array_filter($ids))->not->toBeEmpty()->each->toStartWith('••••');
    $this->getJson('/api/v1/reports/payroll/remittances?month=2026-13')->assertStatus(400);
});

it('gives the year-to-date summary and an employee\'s history', function (): void {
    $this->signInAs(['PAYROLL_APPROVER']);
    $ytd = $this->getJson("/api/v1/reports/payroll/ytd?year={$this->year}")->assertOk()->json();
    $row = $ytd['data'][0];
    expect($row['non_taxable_contributions_centavos'])->toBe($row['sss_centavos'] + $row['philhealth_centavos'] + $row['pagibig_centavos'])
        ->and($ytd['meta']['totals']['gross_centavos'])->toBe($this->released->grossCentavos);

    $this->getJson("/api/v1/reports/payroll/history?employee_id={$this->payrollAna->ulid}&year={$this->year}")->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.run_id', $this->run['id'])
        ->assertJsonPath('meta.totals.net_centavos', $this->released->netCentavos);
});

it('opens to payroll report holders only', function (): void {
    $this->signInAs(['HR']);
    foreach (['register', 'history', 'remittances', 'ytd'] as $report) {
        $this->getJson("/api/v1/reports/payroll/{$report}")->assertForbidden();
    }
});

it('lists the released runs of a year for choosing a register, with their totals', function (): void {
    $this->signInAs(['AUDITOR']);
    $body = $this->getJson("/api/v1/reports/payroll/runs?year={$this->year}")->assertOk()->json();

    expect($body['data'])->toBe([[
        'run_id' => $this->run['id'], 'period_code' => $this->released->periodCode, 'pay_date' => $this->released->payDate,
        'entries' => 1, 'gross_centavos' => $this->released->grossCentavos, 'total_deductions_centavos' => $body['data'][0]['total_deductions_centavos'],
        'net_centavos' => $this->released->netCentavos,
    ]])->and($body['meta']['totals']['net_centavos'])->toBe($this->released->netCentavos)
        ->and($body['meta']['year'])->toBe((int) $this->year);
    $this->getJson('/api/v1/reports/payroll/runs?year=1888')->assertStatus(400);
    $this->getJson('/api/v1/reports/payroll/runs?year=2001')->assertOk()->assertJsonCount(0, 'data');
});
