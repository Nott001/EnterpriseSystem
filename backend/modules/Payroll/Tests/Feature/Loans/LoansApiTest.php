<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

beforeEach(function (): void {
    $this->officer = $this->signInAs(['ACCOUNTING']);
});

it('creates loans and savings deposits, audited, and lists them', function (): void {
    $ana = $this->employee();
    $start = $this->periodId('2026-11-A');

    $loan = $this->postJson('/api/v1/payroll/loans', [
        'employee_id' => $ana->ulid, 'type' => 'salary_loan', 'principal_centavos' => 500_000, 'amortization_centavos' => 50_000, 'start_period_id' => $start,
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->assertJsonPath('data.balance_centavos', 500_000)->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.type_label', 'Salary loan')->assertJsonPath('data.employee.employee_no', $ana->employee_no)
        ->assertJsonPath('data.start_period.code', '2026-11-A')->assertJsonPath('data.ledger', [])->json('data');
    $this->postJson('/api/v1/payroll/loans', [
        'employee_id' => $ana->ulid, 'type' => 'savings_deposit', 'principal_centavos' => 0, 'amortization_centavos' => 10_000, 'start_period_id' => $start,
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->assertJsonPath('data.is_savings', true);

    $this->getJson('/api/v1/payroll/loans?filter[employee_id]='.$ana->ulid)->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/payroll/loans?filter[type]=salary_loan')->assertOk()->assertJsonPath('data.0.id', $loan['id']);
    $this->getJson('/api/v1/payroll/loans?filter[status]=bogus')->assertStatus(400);
    expect(DB::table('aud_logs')->where('action', 'pay_loan.created')->count())->toBe(2);
});

it('validates new loans', function (): void {
    $ana = $this->employee();
    $start = $this->periodId('2026-11-A');

    $this->postJson('/api/v1/payroll/loans', ['employee_id' => $ana->ulid, 'type' => 'car_loan', 'principal_centavos' => -1, 'amortization_centavos' => 0, 'start_period_id' => $start], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(422)->assertJsonValidationErrors(['type', 'principal_centavos', 'amortization_centavos']);
    $this->postJson('/api/v1/payroll/loans', ['employee_id' => $ana->ulid, 'type' => 'sss_loan', 'principal_centavos' => 0, 'amortization_centavos' => 1, 'start_period_id' => $start], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(422)->assertJsonPath('errors.principal_centavos.0', 'Enter the amount borrowed.');
    $this->postJson('/api/v1/payroll/loans', ['employee_id' => '01KB0EMP00000000000000000Z', 'type' => 'sss_loan', 'principal_centavos' => 1, 'amortization_centavos' => 1, 'start_period_id' => $start], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(422)->assertJsonPath('errors.employee_id.0', 'Choose an active employee.');
    $this->postJson('/api/v1/payroll/loans', ['employee_id' => $ana->ulid, 'type' => 'sss_loan', 'principal_centavos' => 1, 'amortization_centavos' => 1, 'start_period_id' => $start, 'balance_centavos' => 5], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(422)->assertJsonPath('errors.balance_centavos.0', 'This field is not allowed.');
});

it('edits the principal until the first posting, then only amortization and status (ADR 034 item 9)', function (): void {
    $run = $this->submittedRun();
    $loan = $this->getJson('/api/v1/payroll/loans/'.$this->payrollSssLoan)->assertOk()->assertJsonPath('data.principal_editable', true)->json('data');

    $loan = $this->patchJson('/api/v1/payroll/loans/'.$loan['id'], ['principal_centavos' => 40_000], ['If-Match' => $loan['etag']])->assertOk()
        ->assertJsonPath('data.balance_centavos', 40_000)->json('data');
    $this->patchJson('/api/v1/payroll/loans/'.$loan['id'], ['balance_centavos' => 1], ['If-Match' => $loan['etag']])->assertStatus(422);

    $this->approveAndRelease($run['id'], $this->makeUser(['ACCOUNTING']));
    $this->switchTo($this->officer);
    $loan = $this->getJson('/api/v1/payroll/loans/'.$loan['id'])->assertOk()->assertJsonPath('data.principal_editable', false)
        ->assertJsonPath('data.balance_centavos', 20_000)
        ->assertJsonPath('data.ledger.0.amount_centavos', 20_000)->assertJsonPath('data.ledger.0.period_code', '2026-11-A')->json('data');

    $this->patchJson('/api/v1/payroll/loans/'.$loan['id'], ['principal_centavos' => 90_000], ['If-Match' => $loan['etag']])->assertStatus(422)
        ->assertJsonPath('errors.principal_centavos.0', 'The principal is fixed once a deduction has been posted.');
    $this->patchJson('/api/v1/payroll/loans/'.$loan['id'], ['amortization_centavos' => 5_000, 'status' => 'paused'], ['If-Match' => $loan['etag']])->assertOk()
        ->assertJsonPath('data.status', 'paused')->assertJsonPath('data.amortization_centavos', 5_000)->assertJsonPath('data.balance_centavos', 20_000);
    $this->patchJson('/api/v1/payroll/loans/'.$loan['id'], ['status' => 'active'])->assertStatus(428);

    expect(DB::table('aud_logs')->where('action', 'pay_loan.updated')->count())->toBe(2);
});

it('needs payroll.prepare for loans', function (string $role): void {
    $this->switchTo($this->makeUser([$role]));
    $this->getJson('/api/v1/payroll/loans')->assertForbidden();
})->with(['TEST_PAYROLL_APPROVER', 'ADMIN', 'HR']);
