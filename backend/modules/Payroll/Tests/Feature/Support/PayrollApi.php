<?php

declare(strict_types=1);

namespace Modules\Payroll\Tests\Feature\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Payroll\Application\Periods\Periods;
use Tests\TestCase;

/**
 * Builds payroll data for feature tests: employees through the Employees use case, periods through the service,
 * runs and entries through the API. Use from a test that uses SignsIn.
 *
 * @mixin TestCase
 */
trait PayrollApi
{
    private int $payrollCounter = 0;

    protected EmployeeRecord $payrollAna;

    protected string $payrollSssLoan = '';

    protected string $payrollSavings = '';

    /** @param array<string, mixed> $overrides */
    protected function employee(array $overrides = []): EmployeeRecord
    {
        $n = ++$this->payrollCounter;

        return EmployeeFixtures::employee(array_merge([
            'first_name' => "Worker{$n}", 'surname' => 'Payroll', 'personal_email' => "worker{$n}@example.test",
            'sss' => sprintf('34-%07d-2', $n), 'tin' => sprintf('123-456-%03d', $n), 'philhealth' => sprintf('12-%09d-2', $n),
            'pagibig' => sprintf('1234-5678-%04d', $n), 'bank_account' => sprintf('0012-3456-%04d', $n),
        ], $overrides));
    }

    protected function periodId(string $code, string $group = 'SEMI_MONTHLY'): string
    {
        $year = (int) substr($code, 0, 4);
        app(Periods::class)->generate($year, $group);

        return (string) DB::table('pay_periods')->where('payroll_group', $group)->where('code', $code)->value('ulid');
    }

    /** @param array<string, mixed> $extra */
    protected function createRun(string $code, string $group = 'SEMI_MONTHLY', array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/payroll/runs', ['period_id' => $this->periodId($code, $group)] + $extra);
    }

    /** @return array<string, mixed> */
    protected function entryOf(string $runId, string $employeeUlid): array
    {
        $entry = (string) DB::table('pay_entries')->join('pay_runs', 'pay_runs.id', '=', 'pay_entries.run_id')
            ->where('pay_runs.ulid', $runId)->where('pay_entries.employee_ulid', $employeeUlid)->value('pay_entries.ulid');

        return $this->getJson("/api/v1/payroll/runs/{$runId}/entries/{$entry}")->assertOk()->json('data');
    }

    /** @param array<string, mixed> $body */
    protected function patchEntry(string $runId, array $entry, array $body): TestResponse
    {
        return $this->patchJson("/api/v1/payroll/runs/{$runId}/entries/{$entry['id']}", $body, ['If-Match' => $entry['etag']]);
    }

    /**
     * A computed, submitted run for one employee ($payrollAna) with an SSS loan (balance 300, 200 a cut-off) and a
     * savings deposit (balance 50, 100 a cut-off).
     *
     * @return array<string, mixed>
     */
    protected function submittedRun(string $code = '2026-11-A'): array
    {
        $this->payrollAna = $this->employee();
        $this->payrollSssLoan = $this->loan($this->payrollAna->ulid, 'sss_loan', 30_000, 20_000);
        $this->payrollSavings = $this->loan($this->payrollAna->ulid, 'savings_deposit', 5_000, 10_000);
        $run = $this->createRun($code)->assertCreated()->json('data');
        $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk();

        return $this->postJson("/api/v1/payroll/runs/{$run['id']}/submit")->assertOk()->assertJsonPath('data.status', 'submitted')->json('data');
    }

    /** Approves and releases as $approver with fresh keys. */
    protected function approveAndRelease(string $runId, UserRecord $approver): void
    {
        $this->reauthAs($approver);
        $this->postJson("/api/v1/payroll/runs/{$runId}/approve", [], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->postJson("/api/v1/payroll/runs/{$runId}/release", [], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    }

    /** An EMPLOYEE account linked to $employeeUlid. */
    protected function linkedEmployeeUser(string $employeeUlid): UserRecord
    {
        $user = $this->makeUser(['EMPLOYEE']);
        DB::table('iam_users')->where('id', $user->id)->update(['employee_ulid' => $employeeUlid, 'version' => DB::raw('version + 1')]);

        return $user->fresh() ?? $user;
    }

    protected function reauthAs(UserRecord $user): void
    {
        $this->switchTo($user);
        $this->satisfyReauth();
    }

    protected function switchTo(UserRecord $user): void
    {
        $this->flushSession();
        $this->signInExisting($user);
    }

    /** A loan row as the Loans API would write it; for tests that only need one to exist. */
    protected function loan(string $employeeUlid, string $type, int $balance, int $amortization, string $startPeriodCode = '2026-01-A', string $status = 'active'): string
    {
        $ulid = sprintf('01KB0PN%019d', ++$this->payrollCounter);
        DB::table('pay_loans')->insert([
            'ulid' => $ulid, 'employee_ulid' => $employeeUlid, 'type' => $type, 'principal_centavos' => $balance,
            'amortization_centavos' => $amortization, 'balance_centavos' => $balance,
            'start_period_id' => DB::table('pay_periods')->where('ulid', $this->periodId($startPeriodCode))->value('id'),
            'status' => $status, 'created_by' => '01KB0USR000000000000000001', 'version' => 1,
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ]);

        return $ulid;
    }
}
