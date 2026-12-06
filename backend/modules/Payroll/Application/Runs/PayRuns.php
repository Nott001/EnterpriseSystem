<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Runs;

use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Employees\Contracts\EmployeeSummary;
use Modules\Payroll\Application\PayrollAudit;
use Modules\Payroll\Application\PayrollErrors;
use Modules\Payroll\Application\Periods\Periods;
use Modules\Payroll\Application\RuleSets\RuleSetPicker;
use Modules\Payroll\Domain\Engine\LineKind;
use Modules\Payroll\Domain\Loans\LoanSchedule;
use Modules\Payroll\Domain\Loans\LoanType;
use Modules\Payroll\Domain\Runs\EntryStatus;
use Modules\Payroll\Domain\Runs\RunStatus;
use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\LoanRecord;
use Modules\Payroll\Infrastructure\Persistence\PeriodRecord;
use Modules\Payroll\Infrastructure\Persistence\RunRecord;
use Modules\Payroll\Infrastructure\Persistence\Versioned;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Creating pay runs and keeping their entries in step with the employee list (spec 10 §3, ADR 034 items 12, 14, 15).
 * Each entry snapshots the employee's number, name, department and position, takes their pay defaults, and is
 * prefilled with this period's loan and savings deductions.
 */
final readonly class PayRuns
{
    public const SUBJECT = 'pay_run';

    public function __construct(
        private TransactionManager $transactions,
        private Versioned $versioned,
        private PayrollAudit $audit,
        private UlidGenerator $ulids,
        private ActorResolver $actors,
        private EmployeeDirectory $employees,
        private Periods $periods,
        private RuleSetPicker $picker,
    ) {}

    /** @param array{period_id: string, rule_set_id?: string|null, rule_set_override_reason?: string|null} $input */
    public function create(array $input): RunRecord
    {
        return $this->transactions->run(function () use ($input): RunRecord {
            $period = $this->periods->find($input['period_id']);
            if (RunRecord::query()->where('period_id', $period->id)->exists()) {
                throw PayrollErrors::runExists();
            }
            $default = $this->picker->pick($period->payroll_group, $period->end_date);
            $chosen = $default;
            $reason = null;
            $override = $input['rule_set_id'] ?? null;
            if ($override !== null && $override !== $default->ulid) {
                $chosen = $this->picker->pick($period->payroll_group, $period->end_date, $override);
                $reason = trim((string) ($input['rule_set_override_reason'] ?? ''));
                if ($reason === '') {
                    throw PayrollErrors::field('rule_set_override_reason', 'Give a reason for using a rule set other than '.$default->code.' v'.$default->version.'.');
                }
            }

            $run = new RunRecord;
            $run->ulid = $this->ulids->generate()->value;
            $run->period_id = $period->id;
            $run->payroll_group = $period->payroll_group;
            $run->rule_set_id = $chosen->id;
            $run->rule_set_override_reason = $reason;
            $run->status = RunStatus::Draft->value;
            $run->headcount = 0;
            $run->gross_centavos = 0;
            $run->deductions_centavos = 0;
            $run->net_centavos = 0;
            $run->created_by = $this->actor();
            try {
                $this->versioned->save($run);
            } catch (UniqueConstraintViolationException) {
                throw PayrollErrors::runExists();
            }

            $added = $this->addMissingEntries($run, $period);
            RunTotals::refresh($run);
            $this->versioned->save($run);
            $this->audit->created('pay_run.created', self::SUBJECT, $run->ulid, [
                'period' => $period->code, 'payroll_group' => $run->payroll_group, 'rule_set' => $chosen->code.' v'.$chosen->version,
                'headcount' => $added,
            ] + ($reason === null ? [] : ['rule_set_override_reason' => $reason]));

            return $run;
        });
    }

    /** Adds eligible employees missing from the run and returns it to DRAFT (ADR 034 item 15). Never removes an entry. */
    public function sync(RunRecord $run): int
    {
        return $this->transactions->run(function () use ($run): int {
            $run = $this->lock($run);
            $status = RunStatus::from($run->status);
            if (! $status->isEditable()) {
                throw $status === RunStatus::Released ? PayrollErrors::released() : PayrollErrors::invalidState('Only a draft or computed run can take new employees.');
            }
            $period = PeriodRecord::query()->findOrFail($run->period_id);
            $added = $this->addMissingEntries($run, $period);
            if ($added > 0) {
                $before = ['status' => $run->status, 'headcount' => (int) $run->headcount];
                $run->status = RunStatus::Draft->value;
                RunTotals::refresh($run);
                $this->versioned->save($run);
                $this->audit->changed('pay_run.synced', self::SUBJECT, $run->ulid, $before, ['status' => $run->status, 'headcount' => (int) $run->headcount]);
            }

            return $added;
        });
    }

    public function find(string $ulid): RunRecord
    {
        return RunRecord::query()->where('ulid', $ulid)->first() ?? throw new NotFound;
    }

    public function findEntry(RunRecord $run, string $ulid): EntryRecord
    {
        return EntryRecord::query()->where('run_id', $run->id)->where('ulid', $ulid)->first() ?? throw new NotFound;
    }

    /** Re-reads the run under a row lock, so concurrent state changes serialize. */
    public function lock(RunRecord $run): RunRecord
    {
        return RunRecord::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
    }

    /** Everyone in the group employed at any point in the period (ADR 034 item 14). */
    private function addMissingEntries(RunRecord $run, PeriodRecord $period): int
    {
        $eligible = [];
        foreach ($this->employees->employedDuringPayrollPeriod(
            $period->payroll_group,
            new \DateTimeImmutable($period->start_date),
            new \DateTimeImmutable($period->end_date),
        ) as $employee) {
            $eligible[$employee->ulid] = $employee;
        }
        $present = array_flip(EntryRecord::query()->where('run_id', $run->id)->pluck('employee_ulid')->all());
        $missing = array_diff_key($eligible, $present);
        uasort($missing, fn (EmployeeSummary $a, EmployeeSummary $b) => strcmp($a->employeeNo, $b->employeeNo));

        foreach ($missing as $employee) {
            $this->addEntry($run, $period, $employee);
        }

        return count($missing);
    }

    private function addEntry(RunRecord $run, PeriodRecord $period, EmployeeSummary $employee): void
    {
        $pay = $this->employees->payDefaults($employee->ulid);
        $entry = new EntryRecord;
        $entry->ulid = $this->ulids->generate()->value;
        $entry->run_id = $run->id;
        $entry->employee_ulid = $employee->ulid;
        $entry->employee_no = $employee->employeeNo;
        $entry->employee_name = $employee->displayName;
        $entry->department_name = $employee->departmentName ?? '';
        $entry->position_title = $employee->positionTitle ?? '';
        $entry->basic_rate_centavos = $pay->basicRateCentavos ?? 0;
        $entry->basic_hours_x100 = $pay->defaultBasicHoursX100 ?? 0;
        $entry->honorarium_rate_centavos = $pay->honorariumRateCentavos ?? 0;
        $entry->honorarium_hours_x100 = 0;
        $entry->other_rate_centavos = $pay->otherRateCentavos ?? 0;
        $entry->other_hours_x100 = 0;
        foreach (RunTotals::RESULT_COLUMNS as $column) {
            $entry->setAttribute($column, 0);
        }
        $entry->status = EntryStatus::Draft->value;
        $entry->warnings = null;
        $entry->edited_by = [];
        $this->versioned->save($entry);

        $loans = [];
        $savings = [];
        foreach (self::deductibleLoans($employee->ulid, $period) as $loan) {
            $type = LoanType::from($loan->type);
            $line = [
                'code' => $type->code(), 'label' => $type->label(), 'loan_id' => $loan->id,
                'amount_centavos' => LoanSchedule::defaultDeduction($type, (int) $loan->balance_centavos, (int) $loan->amortization_centavos),
            ];
            if ($type->isSavings()) {
                $savings[] = $line;
            } else {
                $loans[] = $line;
            }
        }
        EntryLines::replaceEntered($entry, LineKind::Loan, $loans);
        EntryLines::replaceEntered($entry, LineKind::Savings, $savings);
    }

    /**
     * Active loans with a balance, and active savings deposits, that start in or before this period
     * (ADR 034 item 9: paused loans and loans starting later are skipped).
     *
     * @return list<LoanRecord>
     */
    public static function deductibleLoans(string $employeeUlid, PeriodRecord $period): array
    {
        return array_values(LoanRecord::query()
            ->where('employee_ulid', $employeeUlid)->where('status', 'active')
            ->whereIn('start_period_id', PeriodRecord::query()->select('id')->where('start_date', '<=', $period->start_date))
            ->where(fn ($q) => $q->where('type', LoanType::SavingsDeposit->value)->orWhere('balance_centavos', '>', 0))
            ->orderBy('id')->get()->all());
    }

    private function actor(): string
    {
        return $this->actors->currentUserUlid() ?? throw new \LogicException('Pay run changes need a signed-in user.');
    }
}
