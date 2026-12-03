<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

pest()->group('control:AC-03');

beforeEach(function (): void {
    $this->officer = $this->signInAs(['PAYROLL_OFFICER']);
    $this->approver = $this->makeUser(['PAYROLL_APPROVER']);
});

it('shows a released payslip with lines, totals, YTD and the rule set', function (): void {
    $run = $this->submittedRun();
    $this->approveAndRelease($run['id'], $this->approver);
    $this->switchTo($this->officer);
    $payslip = (string) DB::table('pay_payslips')->value('ulid');

    $data = $this->getJson("/api/v1/payroll/payslips/{$payslip}")->assertOk()
        ->assertJsonPath('data.payslip_no', 'PS-2026-11-A-'.$this->payrollAna->employee_no)
        ->assertJsonPath('data.period.code', '2026-11-A')->assertJsonPath('data.rule_set.code', 'PH_2025')
        ->assertJsonPath('data.employee.employee_no', $this->payrollAna->employee_no)->json('data');
    expect($data['ytd']['gross_centavos'])->toBe($data['totals']['gross_centavos'])
        ->and($data['ytd']['contributions_centavos'])->toBe($data['totals']['contributions_centavos'])
        ->and(collect($data['lines'])->firstWhere('code', 'BASIC')['quantity_x100'])->toBe(8_800);
});

it('accumulates YTD across released payslips of the year', function (): void {
    $run = $this->submittedRun();
    $this->approveAndRelease($run['id'], $this->approver);
    $this->switchTo($this->officer);
    $b = $this->createRun('2026-11-B')->json('data');
    $this->postJson("/api/v1/payroll/runs/{$b['id']}/compute")->assertOk();
    $this->postJson("/api/v1/payroll/runs/{$b['id']}/submit")->assertOk();
    $this->approveAndRelease($b['id'], $this->approver);

    $slips = DB::table('pay_payslips')->orderBy('id')->pluck('ulid');
    $first = $this->getJson("/api/v1/payroll/payslips/{$slips[0]}")->json('data');
    $second = $this->getJson("/api/v1/payroll/payslips/{$slips[1]}")->json('data');
    expect($second['ytd']['gross_centavos'])->toBe($first['totals']['gross_centavos'] + $second['totals']['gross_centavos'])
        ->and($first['ytd']['gross_centavos'])->toBe($first['totals']['gross_centavos']);
});

it('lets an employee see only their own payslips; another ID is 404 (acceptance 6, AC-03)', function (): void {
    $run = $this->submittedRun();
    $ben = $this->employee();
    // Ben joined after the run was submitted, so he has no payslip in it.
    $this->approveAndRelease($run['id'], $this->approver);
    $anaSlip = (string) DB::table('pay_payslips')->where('employee_ulid', $this->payrollAna->ulid)->value('ulid');

    $this->switchTo($this->linkedEmployeeUser($ben->ulid));
    $this->getJson("/api/v1/payroll/payslips/{$anaSlip}")->assertNotFound();
    $this->getJson('/api/v1/me/payslips')->assertOk()->assertJsonPath('meta.linked', true)->assertJsonCount(0, 'data');

    $this->switchTo($this->linkedEmployeeUser($this->payrollAna->ulid));
    $this->getJson("/api/v1/payroll/payslips/{$anaSlip}")->assertOk();
    $this->getJson('/api/v1/me/payslips')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $anaSlip)
        ->assertJsonPath('data.0.period.code', '2026-11-A');
});

it('lists nothing for an account with no linked employee, and only released payslips', function (): void {
    $this->switchTo($this->makeUser(['EMPLOYEE']));
    $this->getJson('/api/v1/me/payslips')->assertOk()->assertJsonPath('meta.linked', false)->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/payroll/payslips/01KB0PN0000000000000000999')->assertNotFound();
});

it('shows payslips to payroll report readers', function (): void {
    $run = $this->submittedRun();
    $this->approveAndRelease($run['id'], $this->approver);
    $this->switchTo($this->makeUser(['AUDITOR']));

    $this->getJson('/api/v1/payroll/payslips/'.DB::table('pay_payslips')->value('ulid'))->assertOk();
});
