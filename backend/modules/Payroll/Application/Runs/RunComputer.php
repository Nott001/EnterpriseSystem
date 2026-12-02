<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Runs;

use Modules\Payroll\Application\PayrollAudit;
use Modules\Payroll\Application\PayrollErrors;
use Modules\Payroll\Application\RuleSets\RuleSets;
use Modules\Payroll\Domain\Engine\PayCalculator;
use Modules\Payroll\Domain\Engine\PayResult;
use Modules\Payroll\Domain\Engine\PriorCutoff;
use Modules\Payroll\Domain\Engine\PriorCutoffContext;
use Modules\Payroll\Domain\Runs\EntryStatus;
use Modules\Payroll\Domain\Runs\RunStatus;
use Modules\Payroll\Infrastructure\Persistence\EntryLineRecord;
use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\PeriodRecord;
use Modules\Payroll\Infrastructure\Persistence\RuleSetRecord;
use Modules\Payroll\Infrastructure\Persistence\RunRecord;
use Modules\Payroll\Infrastructure\Persistence\Versioned;
use Modules\Shared\Application\TransactionManager;

/**
 * Compute (spec 10 §3): runs the engine for every entry, or the chosen ones, and stores the lines, totals and
 * warnings. Only the computed lines are regenerated (ADR 034 item 4). Cut-off 2 trues up against the released
 * cut-off 1 entry of the same month, and can't run while that run is unreleased (ADR 034 item 6).
 */
final readonly class RunComputer
{
    public function __construct(
        private TransactionManager $transactions,
        private Versioned $versioned,
        private PayrollAudit $audit,
        private PayCalculator $calculator,
        private PayRuns $runs,
    ) {}

    /** @param list<string>|null $entryUlids */
    public function compute(RunRecord $run, ?array $entryUlids = null): RunRecord
    {
        return $this->transactions->run(function () use ($run, $entryUlids): RunRecord {
            $run = $this->runs->lock($run);
            $status = RunStatus::from($run->status);
            if (! $status->isEditable()) {
                throw $status === RunStatus::Released ? PayrollErrors::released() : PayrollErrors::invalidState('Only a draft or computed run can be computed.');
            }
            $period = PeriodRecord::query()->findOrFail($run->period_id);
            $ruleSet = RuleSets::parse(RuleSetRecord::query()->findOrFail($run->rule_set_id));
            $priors = $period->cutoff_index === 2 ? self::priorCutoffs($period) : null;

            $query = EntryRecord::query()->where('run_id', $run->id)->orderBy('employee_no');
            if ($entryUlids !== null) {
                $query->whereIn('ulid', $entryUlids);
            }
            $entries = $query->get();
            if ($entryUlids !== null && $entries->count() !== count(array_unique($entryUlids))) {
                throw PayrollErrors::field('entry_ids', 'Choose entries from this run.');
            }

            $errors = 0;
            foreach ($entries as $entry) {
                $context = $priors === null
                    ? PriorCutoffContext::firstCutoff()
                    : PriorCutoffContext::secondCutoff($priors[$entry->employee_ulid] ?? null);
                $result = $this->calculator->compute(EntryLines::inputs($entry, EntryLines::of($entry)), $ruleSet, $context);
                EntryLines::replaceComputed($entry, $result->lines);
                self::store($entry, $result);
                $this->versioned->save($entry, force: true);
                $errors += $result->isBlocked() ? 1 : 0;
            }

            $before = ['status' => $run->status];
            $drafts = EntryRecord::query()->where('run_id', $run->id)->where('status', EntryStatus::Draft->value)->exists();
            $run->status = ($drafts ? RunStatus::Draft : RunStatus::Computed)->value;
            RunTotals::refresh($run);
            $this->versioned->save($run, force: true);
            $this->audit->event('pay_run.computed', PayRuns::SUBJECT, $run->ulid, $before, [
                'status' => $run->status, 'entries' => $entries->count(), 'errors' => $errors,
            ]);

            return $run;
        });
    }

    /** Copies the result onto the entry. Savings deposits are stored within `loans_centavos` (ADR 034 build notes). */
    public static function store(EntryRecord $entry, PayResult $result): void
    {
        $entry->gross_centavos = max(0, $result->grossCentavos);
        $entry->sss_centavos = $result->sssCentavos;
        $entry->philhealth_centavos = $result->philhealthCentavos;
        $entry->pagibig_centavos = $result->pagibigCentavos;
        $entry->taxable_centavos = $result->taxableCentavos;
        $entry->tax_centavos = $result->taxCentavos;
        $entry->loans_centavos = $result->loansCentavos + $result->savingsCentavos;
        $entry->other_deductions_centavos = $result->otherDeductionsCentavos;
        $entry->total_deductions_centavos = $result->totalDeductionsCentavos;
        $entry->net_centavos = $result->netCentavos;
        $entry->status = ($result->isBlocked() ? EntryStatus::Error : EntryStatus::Computed)->value;
        $warnings = $result->warnings;
        if ($result->error !== null) {
            array_unshift($warnings, $result->error);
        }
        $entry->warnings = $warnings === [] ? null : $warnings;
    }

    /**
     * What each employee's released cut-off 1 entry of the same month based and deducted.
     *
     * @return array<string, PriorCutoff>
     */
    private static function priorCutoffs(PeriodRecord $period): array
    {
        $first = PeriodRecord::query()->where('payroll_group', $period->payroll_group)->where('cutoff_index', 1)
            ->where('code', substr($period->code, 0, 7).'-A')->first();
        $run = $first === null ? null : RunRecord::query()->where('period_id', $first->id)->first();
        if ($run === null) {
            return [];
        }
        if ($run->status !== RunStatus::Released->value) {
            throw PayrollErrors::priorCutoffNotReleased();
        }

        $priors = [];
        $entries = EntryRecord::query()->where('run_id', $run->id)->get();
        $basics = EntryLineRecord::query()->whereIn('entry_id', $entries->pluck('id')->all() ?: [0])
            ->where('kind', 'earning')->where('code', 'BASIC')->pluck('amount_centavos', 'entry_id');
        foreach ($entries as $entry) {
            $priors[$entry->employee_ulid] = new PriorCutoff(
                (int) $entry->gross_centavos, (int) ($basics[$entry->id] ?? 0),
                (int) $entry->sss_centavos, (int) $entry->philhealth_centavos, (int) $entry->pagibig_centavos,
            );
        }

        return $priors;
    }
}
