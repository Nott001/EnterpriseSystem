<?php

declare(strict_types=1);

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\Payroll\Contracts\Events\PayRunApproved;
use Modules\Payroll\Contracts\Events\PayRunReleased;
use Modules\Payroll\Contracts\Events\PayRunSubmitted;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

pest()->group('control:AC-05');

beforeEach(function (): void {
    $this->officer = $this->signInAs(['ACCOUNTING']);
    $this->approver = $this->makeUser(['ACCOUNTING']);
    $this->keyA = (string) Str::uuid();
    $this->keyB = (string) Str::uuid();
});

it('runs the whole workflow and emits events after commit', function (): void {
    Event::fake([PayRunSubmitted::class, PayRunApproved::class, PayRunReleased::class]);
    $run = $this->submittedRun();
    expect($run['submitted_by']['id'])->toBe($this->officer->ulid);

    $this->reauthAs($this->approver);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve", [], ['Idempotency-Key' => $this->keyA])->assertOk()
        ->assertJsonPath('data.status', 'approved')->assertJsonPath('data.approved_by.id', $this->approver->ulid);
    $released = $this->postJson("/api/v1/payroll/runs/{$run['id']}/release", [], ['Idempotency-Key' => $this->keyB])->assertOk()
        ->assertJsonPath('data.status', 'released')->json('data');

    Event::assertDispatched(PayRunSubmitted::class);
    Event::assertDispatched(PayRunApproved::class);
    Event::assertDispatched(PayRunReleased::class, fn (PayRunReleased $e) => $e->runUlid === $run['id'] && $e->periodCode === '2026-11-A'
        && $e->headcount === 1 && $e->netCentavos === $released['totals']['net_centavos']);
    expect(DB::table('aud_logs')->whereIn('action', ['pay_run.submitted', 'pay_run.approved', 'pay_run.released'])->count())->toBe(3);
});

it('posts the ledger and payslips on release; loans decrement and close at 0, savings grow (acceptance 7)', function (): void {
    $run = $this->submittedRun();
    expect(DB::table('pay_loans')->where('ulid', $this->payrollSssLoan)->value('balance_centavos'))->toBe(30_000);

    $this->reauthAs($this->approver);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve", [], ['Idempotency-Key' => $this->keyA])->assertOk();
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/release", [], ['Idempotency-Key' => $this->keyB])->assertOk();

    $loans = DB::table('pay_loans')->whereIn('ulid', [$this->payrollSssLoan, $this->payrollSavings])->get()->keyBy('ulid');
    expect($loans[$this->payrollSssLoan]->balance_centavos)->toBe(10_000)->and($loans[$this->payrollSssLoan]->status)->toBe('active')
        ->and($loans[$this->payrollSavings]->balance_centavos)->toBe(15_000)
        ->and(DB::table('pay_loan_ledger')->orderBy('id')->pluck('balance_after_centavos')->all())->toBe([10_000, 15_000])
        ->and(DB::table('pay_payslips')->value('payslip_no'))->toBe('PS-2026-11-A-'.$this->payrollAna->employee_no);

    // The next cut-off deducts the last 10,000 and closes the loan.
    $this->switchTo($this->officer);
    $b = $this->createRun('2026-11-B')->json('data');
    $this->postJson("/api/v1/payroll/runs/{$b['id']}/compute")->assertOk();
    $this->postJson("/api/v1/payroll/runs/{$b['id']}/submit")->assertOk();
    $this->reauthAs($this->approver);
    $this->postJson("/api/v1/payroll/runs/{$b['id']}/approve", [], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    $this->postJson("/api/v1/payroll/runs/{$b['id']}/release", [], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();

    expect(DB::table('pay_loans')->where('ulid', $this->payrollSssLoan)->first(['balance_centavos', 'status']))
        ->toEqual((object) ['balance_centavos' => 0, 'status' => 'closed']);
});

it('gives each released entry its payslip id, and the entry drawer the other-deduction labels', function (): void {
    $run = $this->submittedRun();
    $entry = $this->getJson("/api/v1/payroll/runs/{$run['id']}")->assertOk()->json('data.entries.data.0');
    expect($entry['payslip_id'])->toBeNull();
    $this->getJson("/api/v1/payroll/runs/{$run['id']}/entries/{$entry['id']}")->assertOk()
        ->assertJsonPath('data.other_deduction_labels.OTHER_1', 'Other 1')->assertJsonPath('data.payslip_id', null);

    $this->approveAndRelease($run['id'], $this->approver);
    $payslip = DB::table('pay_payslips')->value('ulid');
    $this->getJson("/api/v1/payroll/runs/{$run['id']}")->assertOk()->assertJsonPath('data.entries.data.0.payslip_id', $payslip);
    $this->getJson("/api/v1/payroll/runs/{$run['id']}/entries/{$entry['id']}")->assertOk()->assertJsonPath('data.payslip_id', $payslip);
});

it('is idempotent: a retry with the same key replays and posts the ledger once (acceptance 5)', function (): void {
    $run = $this->submittedRun();
    $this->reauthAs($this->approver);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve", [], ['Idempotency-Key' => $this->keyA])->assertOk();

    $first = $this->postJson("/api/v1/payroll/runs/{$run['id']}/release", [], ['Idempotency-Key' => $this->keyB])->assertOk();
    $retry = $this->postJson("/api/v1/payroll/runs/{$run['id']}/release", [], ['Idempotency-Key' => $this->keyB])->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true');
    expect($retry->json('data'))->toEqual($first->json('data'))
        ->and(DB::table('pay_loan_ledger')->count())->toBe(2);

    $this->postJson("/api/v1/payroll/runs/{$run['id']}/release", [], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(409)
        ->assertJsonPath('code', 'PAYRUN_INVALID_STATE');
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/release")->assertStatus(428);

    $row = (array) DB::table('pay_loan_ledger')->first(['loan_id', 'entry_id', 'amount_centavos', 'balance_after_centavos', 'posted_at']);
    expect(fn () => DB::table('pay_loan_ledger')->insert($row))->toThrow(UniqueConstraintViolationException::class);
});

it('keeps the preparer and editors from approving, rejecting or releasing (ADR 034 item 5)', function (): void {
    $run = $this->submittedRun();
    $this->satisfyReauth();
    $officerApprover = $this->makeUser(['ACCOUNTING']);

    // The officer holds payroll.approve (Accounting, ADR 042) but prepared and submitted this run.
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve", [], ['Idempotency-Key' => $this->keyA])->assertForbidden()
        ->assertJsonPath('code', 'PAYRUN_SOD_VIOLATION');

    // An approver who edited an entry in this run.
    $this->switchTo($officerApprover);
    $this->satisfyReauth();
    DB::table('pay_entries')->update(['edited_by' => json_encode([$officerApprover->ulid])]);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve", [], ['Idempotency-Key' => $this->keyB])->assertForbidden()
        ->assertJsonPath('code', 'PAYRUN_SOD_VIOLATION');
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/reject", ['reason' => 'Mine'])->assertForbidden()->assertJsonPath('code', 'PAYRUN_SOD_VIOLATION');
});

it('tells the viewer whether they may approve, reject or release the run (ADR 042)', function (): void {
    $run = $this->submittedRun();
    expect($run['may_decide'])->toBeFalse();
    $this->getJson("/api/v1/payroll/runs/{$run['id']}")->assertOk()->assertJsonPath('data.may_decide', false);

    $this->switchTo($this->approver);
    $this->getJson("/api/v1/payroll/runs/{$run['id']}")->assertOk()->assertJsonPath('data.may_decide', true);

    DB::table('pay_entries')->update(['edited_by' => json_encode([$this->approver->ulid])]);
    $this->getJson("/api/v1/payroll/runs/{$run['id']}")->assertOk()->assertJsonPath('data.may_decide', false);
});

it('lets an approver approve a run that holds their own entry', function (): void {
    $run = $this->submittedRun();
    DB::table('iam_users')->where('id', $this->approver->id)->update(['employee_ulid' => $this->payrollAna->ulid, 'version' => DB::raw('version + 1')]);
    $this->approver = $this->approver->fresh();

    $this->reauthAs($this->approver);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve", [], ['Idempotency-Key' => $this->keyA])->assertOk();
});

it('needs re-auth to approve, reject and release', function (string $action): void {
    $run = $this->submittedRun();
    $this->switchTo($this->approver);

    $this->postJson("/api/v1/payroll/runs/{$run['id']}/{$action}", ['reason' => 'Check'], ['Idempotency-Key' => $this->keyA])->assertStatus(401)
        ->assertJsonPath('code', 'REAUTH_REQUIRED');
})->with(['approve', 'reject', 'release']);

it('rejects with a reason back to DRAFT, then the run can go round again', function (): void {
    $run = $this->submittedRun();
    $this->reauthAs($this->approver);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/reject", [])->assertStatus(422)->assertJsonPath('errors.reason.0', 'Give a reason for rejecting the run.');
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/reject", ['reason' => 'Hours for Ana are wrong'])->assertOk()
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.rejected_reason', 'Hours for Ana are wrong');
    expect(DB::table('aud_logs')->where('action', 'pay_run.rejected')->value('reason'))->toBe('Hours for Ana are wrong');

    $this->switchTo($this->officer);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/submit")->assertStatus(409)->assertJsonPath('code', 'PAYRUN_INVALID_STATE');
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk();
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/submit")->assertOk()->assertJsonPath('data.rejected_reason', null);
});

it('refuses to submit while entries have errors or are not computed', function (): void {
    $ana = $this->employee();
    $run = $this->createRun('2026-11-A')->json('data');
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/submit")->assertStatus(409)->assertJsonPath('code', 'PAYRUN_INVALID_STATE');

    $entry = $this->entryOf($run['id'], $ana->ulid);
    $this->patchEntry($run['id'], $entry, ['other_deductions' => [['code' => 'OTHER_1', 'amount_centavos' => 9_000_000]]])->assertOk();
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk();
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/submit")->assertStatus(422)->assertJsonPath('code', 'PAYRUN_HAS_ERRORS');
});

it('refuses every mutation on a released run with 409 (acceptance 4)', function (): void {
    $run = $this->submittedRun();
    $this->reauthAs($this->approver);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve", [], ['Idempotency-Key' => $this->keyA])->assertOk();
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/release", [], ['Idempotency-Key' => $this->keyB])->assertOk();
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/reject", ['reason' => 'Too late'])->assertStatus(409);

    $this->switchTo($this->officer);
    $entry = $this->entryOf($run['id'], $this->payrollAna->ulid);
    $this->patchEntry($run['id'], $entry, ['basic_hours_x100' => 1])->assertStatus(409)->assertJsonPath('code', 'PAYRUN_INVALID_STATE');
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertStatus(409);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/sync-entries")->assertStatus(409);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/submit")->assertStatus(409);
});

it('trues up cut-off 2 against the released cut-off 1 entry (ADR 034 item 6)', function (): void {
    $run = $this->submittedRun();
    $this->reauthAs($this->approver);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve", [], ['Idempotency-Key' => $this->keyA])->assertOk();
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/release", [], ['Idempotency-Key' => $this->keyB])->assertOk();
    $first = $this->entryOf($run['id'], $this->payrollAna->ulid)['results'];

    $this->switchTo($this->officer);
    $b = $this->createRun('2026-11-B')->json('data');
    $this->postJson("/api/v1/payroll/runs/{$b['id']}/compute")->assertOk();
    $second = $this->entryOf($b['id'], $this->payrollAna->ulid)['results'];

    // Same gross both cut-offs: the month's contributions split evenly between them.
    expect($second['gross_centavos'])->toBe($first['gross_centavos'])
        ->and($first['sss_centavos'] + $second['sss_centavos'])->toBe(2 * $first['sss_centavos'])
        ->and($second['pagibig_centavos'])->toBe($first['pagibig_centavos']);
});
