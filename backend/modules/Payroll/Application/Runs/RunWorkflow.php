<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Runs;

use Modules\Payroll\Application\PayrollAudit;
use Modules\Payroll\Application\PayrollErrors;
use Modules\Payroll\Contracts\Events\PayRunApproved;
use Modules\Payroll\Contracts\Events\PayRunReleased;
use Modules\Payroll\Contracts\Events\PayRunSubmitted;
use Modules\Payroll\Domain\Engine\LineKind;
use Modules\Payroll\Domain\Loans\LoanSchedule;
use Modules\Payroll\Domain\Loans\LoanStatus;
use Modules\Payroll\Domain\Loans\LoanType;
use Modules\Payroll\Domain\Runs\EntryStatus;
use Modules\Payroll\Domain\Runs\PayslipNumber;
use Modules\Payroll\Domain\Runs\RunStatus;
use Modules\Payroll\Domain\Runs\SegregationOfDuties;
use Modules\Payroll\Infrastructure\Persistence\EntryLineRecord;
use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\LedgerRecord;
use Modules\Payroll\Infrastructure\Persistence\LoanRecord;
use Modules\Payroll\Infrastructure\Persistence\PayslipRecord;
use Modules\Payroll\Infrastructure\Persistence\PeriodRecord;
use Modules\Payroll\Infrastructure\Persistence\RunRecord;
use Modules\Payroll\Infrastructure\Persistence\Versioned;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Submit, approve, reject and release (spec 10 §3, ADR 034 item 5). Approve, reject and release need someone outside
 * the run (SoD). Release locks the run, posts each loan and savings deduction to the ledger once, moves the balances
 * (a loan closes at 0), publishes the payslips and emits PayRunReleased. Every change is audited (LOG-03).
 */
final readonly class RunWorkflow
{
    public function __construct(
        private TransactionManager $transactions,
        private Versioned $versioned,
        private PayrollAudit $audit,
        private ActorResolver $actors,
        private UlidGenerator $ulids,
        private Clock $clock,
        private EventBus $events,
        private PayRuns $runs,
    ) {}

    public function submit(RunRecord $run): RunRecord
    {
        return $this->transactions->run(function () use ($run): RunRecord {
            $run = $this->expect($run, [RunStatus::Computed], 'Compute the run before submitting it.');
            if ((int) $run->headcount === 0) {
                throw PayrollErrors::invalidState('This run has no entries to submit.');
            }
            $pending = EntryRecord::query()->where('run_id', $run->id)->where('status', '!=', EntryStatus::Computed->value)->count();
            if ($pending > 0) {
                throw PayrollErrors::hasErrors($pending);
            }
            $run->submitted_by = $this->actor();
            $run->submitted_at = $this->versioned->now();
            $run->rejected_reason = null;

            return $this->move($run, RunStatus::Submitted, 'pay_run.submitted', PayRunSubmitted::class);
        });
    }

    public function approve(RunRecord $run): RunRecord
    {
        return $this->transactions->run(function () use ($run): RunRecord {
            $run = $this->expect($run, [RunStatus::Submitted], 'Only a submitted run can be approved.');
            $this->assertOutsider($run, 'approve');
            $run->approved_by = $this->actor();
            $run->approved_at = $this->versioned->now();

            return $this->move($run, RunStatus::Approved, 'pay_run.approved', PayRunApproved::class);
        });
    }

    public function reject(RunRecord $run, string $reason): RunRecord
    {
        return $this->transactions->run(function () use ($run, $reason): RunRecord {
            $run = $this->expect($run, [RunStatus::Submitted, RunStatus::Approved], 'Only a submitted or approved run can be rejected.');
            $this->assertOutsider($run, 'reject');
            $run->rejected_reason = $reason;
            $run->approved_by = null;
            $run->approved_at = null;

            return $this->move($run, RunStatus::Draft, 'pay_run.rejected', null, $reason);
        });
    }

    public function release(RunRecord $run): RunRecord
    {
        return $this->transactions->run(function () use ($run): RunRecord {
            $run = $this->expect($run, [RunStatus::Approved], 'Only an approved run can be released.');
            $this->assertOutsider($run, 'release');
            $period = PeriodRecord::query()->findOrFail($run->period_id);
            $now = $this->versioned->now();

            $entries = EntryRecord::query()->where('run_id', $run->id)->orderBy('id')->get();
            $payslips = [];
            foreach ($entries as $entry) {
                $this->post($entry, $now);
                $payslips[] = [
                    'ulid' => $this->ulids->generate()->value, 'entry_id' => $entry->id,
                    'payslip_no' => PayslipNumber::for($period->code, $entry->employee_no),
                    'employee_ulid' => $entry->employee_ulid, 'published_at' => $now,
                ];
            }
            if ($payslips !== []) {
                PayslipRecord::query()->insert($payslips);
            }
            $run->released_by = $this->actor();
            $run->released_at = $now;

            return $this->move($run, RunStatus::Released, 'pay_run.released', PayRunReleased::class);
        });
    }

    /** Posts the entry's loan and savings lines: one ledger row per (loan, entry), enforced by a unique key. */
    private function post(EntryRecord $entry, string $now): void
    {
        $lines = EntryLineRecord::query()->where('entry_id', $entry->id)
            ->whereIn('kind', [LineKind::Loan->value, LineKind::Savings->value])->whereNotNull('loan_id')->orderBy('sort')->get();
        foreach ($lines as $line) {
            $amount = (int) $line->amount_centavos;
            if ($amount === 0) {
                continue;
            }
            /** @var LoanRecord $loan */
            $loan = LoanRecord::query()->whereKey($line->loan_id)->lockForUpdate()->firstOrFail();
            $before = ['balance_centavos' => (int) $loan->balance_centavos, 'status' => $loan->status];
            $posted = LoanSchedule::post(LoanType::from($loan->type), (int) $loan->balance_centavos, LoanStatus::from($loan->status), $amount);
            $loan->balance_centavos = $posted['balance_centavos'];
            $loan->status = $posted['status']->value;
            $this->versioned->save($loan);
            LedgerRecord::query()->insert([
                'loan_id' => $loan->id, 'entry_id' => $entry->id, 'amount_centavos' => $amount,
                'balance_after_centavos' => $posted['balance_centavos'], 'posted_at' => $now,
            ]);
            $this->audit->changed('pay_loan.posted', 'pay_loan', $loan->ulid, $before, [
                'balance_centavos' => (int) $loan->balance_centavos, 'status' => $loan->status,
            ]);
        }
    }

    /** @param list<RunStatus> $allowed */
    private function expect(RunRecord $run, array $allowed, string $message): RunRecord
    {
        $run = $this->runs->lock($run);
        $status = RunStatus::from($run->status);
        if (! in_array($status, $allowed, true)) {
            throw $status === RunStatus::Released ? PayrollErrors::released() : PayrollErrors::invalidState($message);
        }

        return $run;
    }

    /**
     * Whether the signed-in user may approve, reject or release the run under ADR 034 item 5. Permissions are checked
     * separately; this lets the page hide actions the server would refuse (ADR 042: Accounting both prepares and approves).
     */
    public function mayDecide(RunRecord $run): bool
    {
        $editors = [];
        foreach (EntryRecord::query()->where('run_id', $run->id)->pluck('edited_by') as $json) {
            $list = is_string($json) ? json_decode($json, true) : $json;
            array_push($editors, ...(is_array($list) ? array_values(array_filter($list, is_string(...))) : []));
        }

        return SegregationOfDuties::allows($this->actor(), $run->created_by, $run->submitted_by, array_values(array_unique($editors)));
    }

    private function assertOutsider(RunRecord $run, string $verb): void
    {
        if (! $this->mayDecide($run)) {
            throw PayrollErrors::sod("You prepared, submitted or edited this run, so someone else must {$verb} it.");
        }
    }

    /** @param class-string<PayRunSubmitted|PayRunApproved|PayRunReleased>|null $event */
    private function move(RunRecord $run, RunStatus $to, string $action, ?string $event, ?string $reason = null): RunRecord
    {
        $before = ['status' => $run->status];
        $run->status = $to->value;
        $this->versioned->save($run, force: true);
        $this->audit->event($action, PayRuns::SUBJECT, $run->ulid, $before, [
            'status' => $run->status, 'headcount' => (int) $run->headcount, 'gross_centavos' => (int) $run->gross_centavos,
            'net_centavos' => (int) $run->net_centavos,
        ], $reason);
        if ($event !== null) {
            $period = PeriodRecord::query()->findOrFail($run->period_id);
            $this->afterCommit(new $event(
                $this->ulids->generate(), $this->clock->now(), $run->ulid, $period->code, $run->payroll_group, $period->pay_date,
                (int) $run->headcount, (int) $run->gross_centavos, (int) $run->net_centavos,
            ));
        }

        return $run;
    }

    private function afterCommit(DomainEvent $event): void
    {
        $this->transactions->afterCommit(fn () => $this->events->publish($event));
    }

    private function actor(): string
    {
        return $this->actors->currentUserUlid() ?? throw new \LogicException('Pay run changes need a signed-in user.');
    }
}
