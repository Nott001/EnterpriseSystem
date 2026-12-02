<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Runs;

use Modules\Identity\Contracts\CurrentUser;
use Modules\Payroll\Application\PayrollAudit;
use Modules\Payroll\Application\PayrollErrors;
use Modules\Payroll\Domain\Engine\LineKind;
use Modules\Payroll\Domain\Loans\LoanSchedule;
use Modules\Payroll\Domain\Loans\LoanType;
use Modules\Payroll\Domain\Runs\EntryStatus;
use Modules\Payroll\Domain\Runs\RunStatus;
use Modules\Payroll\Infrastructure\Persistence\EntryLineRecord;
use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\LoanRecord;
use Modules\Payroll\Infrastructure\Persistence\RunRecord;
use Modules\Payroll\Infrastructure\Persistence\Versioned;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * Edits one entry's inputs (spec 10 §3, ADR 034 items 4–5): rates (a change needs a reason), hours, and the lines
 * people enter. The entry and the run go back to DRAFT, and the editor joins the entry's `edited_by` for the
 * segregation-of-duties check. Nobody edits their own entry.
 */
final readonly class EntryEditor
{
    public const SUBJECT = 'pay_entry';

    private const RATES = [
        'basic_rate_centavos' => ['BASIC', 'Basic pay'],
        'honorarium_rate_centavos' => ['HONORARIUM', 'Honorarium'],
        'other_rate_centavos' => ['OTHER_INCOME', 'Other income'],
    ];

    private const HOURS = ['basic_hours_x100', 'honorarium_hours_x100', 'other_hours_x100'];

    public function __construct(
        private TransactionManager $transactions,
        private Versioned $versioned,
        private PayrollAudit $audit,
        private CurrentUser $currentUser,
        private SettingsReader $settings,
        private PayRuns $runs,
    ) {}

    /**
     * @param  array{
     *     basic_rate_centavos?: int, basic_hours_x100?: int, honorarium_rate_centavos?: int, honorarium_hours_x100?: int,
     *     other_rate_centavos?: int, other_hours_x100?: int, rate_change_reason?: string|null,
     *     loans?: list<array{loan_id: string, amount_centavos: int, reason?: string|null}>,
     *     other_deductions?: list<array{code: string, amount_centavos: int, note?: string|null}>,
     *     adjustments?: list<array{label: string, amount_centavos: int, reference_entry_id?: string|null, note?: string|null}>
     * }  $input
     */
    public function update(RunRecord $run, EntryRecord $entry, array $input): EntryRecord
    {
        return $this->transactions->run(function () use ($run, $entry, $input): EntryRecord {
            $run = $this->runs->lock($run);
            $status = RunStatus::from($run->status);
            if (! $status->isEditable()) {
                throw $status === RunStatus::Released ? PayrollErrors::released() : PayrollErrors::invalidState('Entries can change only while the run is a draft or computed. Reject the run first.');
            }
            $identity = $this->currentUser->identity();
            if ($identity === null) {
                throw new \LogicException('Entry edits need a signed-in user.');
            }
            if ($identity->employeeUlid !== null && $identity->employeeUlid === $entry->employee_ulid) {
                throw PayrollErrors::sod("You can't edit your own pay entry. Ask another payroll officer.");
            }

            $before = $this->snapshot($entry);
            $reason = trim((string) ($input['rate_change_reason'] ?? ''));
            foreach (self::RATES as $field => [$code, $label]) {
                if (array_key_exists($field, $input) && (int) $input[$field] !== (int) $entry->getAttribute($field)) {
                    if ($reason === '') {
                        throw PayrollErrors::field('rate_change_reason', 'Give a reason for changing a rate.');
                    }
                    $entry->setAttribute($field, (int) $input[$field]);
                    EntryLines::noteEarning($entry, $code, $label, $reason);
                }
            }
            foreach (self::HOURS as $field) {
                if (array_key_exists($field, $input)) {
                    $entry->setAttribute($field, (int) $input[$field]);
                }
            }
            if (array_key_exists('loans', $input)) {
                $this->replaceLoans($entry, $input['loans']);
            }
            if (array_key_exists('other_deductions', $input)) {
                $this->replaceOthers($entry, $input['other_deductions']);
            }
            if (array_key_exists('adjustments', $input)) {
                $this->replaceAdjustments($entry, $input['adjustments']);
            }

            $editors = $entry->edited_by;
            if (! in_array($identity->ulid, $editors, true)) {
                $editors[] = $identity->ulid;
                $entry->edited_by = $editors;
            }
            $entry->status = EntryStatus::Draft->value;
            $this->versioned->save($entry, force: true);

            if ($run->status !== RunStatus::Draft->value) {
                $this->audit->event('pay_run.reopened', PayRuns::SUBJECT, $run->ulid, ['status' => $run->status], ['status' => RunStatus::Draft->value]);
                $run->status = RunStatus::Draft->value;
            }
            $this->versioned->save($run, force: true);
            $this->audit->changed('pay_entry.updated', self::SUBJECT, $entry->ulid, $before, $this->snapshot($entry), $reason === '' ? null : $reason);

            return $entry;
        });
    }

    /** @param list<array{loan_id: string, amount_centavos: int, reason?: string|null}> $items */
    private function replaceLoans(EntryRecord $entry, array $items): void
    {
        $current = EntryLineRecord::query()->where('entry_id', $entry->id)->whereIn('kind', [LineKind::Loan->value, LineKind::Savings->value])
            ->get()->keyBy('loan_id');
        $lines = [LineKind::Loan->value => [], LineKind::Savings->value => []];
        $seen = [];
        foreach (array_values($items) as $i => $item) {
            $loan = LoanRecord::query()->where('ulid', $item['loan_id'])->where('employee_ulid', $entry->employee_ulid)->first();
            if ($loan === null || isset($seen[$loan->id])) {
                throw PayrollErrors::field("loans.{$i}.loan_id", $loan === null ? "Choose one of this employee's loans." : 'This loan is listed twice.');
            }
            $seen[$loan->id] = true;
            $type = LoanType::from($loan->type);
            $amount = (int) $item['amount_centavos'];
            try {
                LoanSchedule::checkDeduction($type, (int) $loan->balance_centavos, $amount);
            } catch (DomainRuleViolation $e) {
                throw PayrollErrors::field("loans.{$i}.amount_centavos", $e->getMessage(), $e->errorCode());
            }
            $existing = $current->get($loan->id);
            $default = $existing === null
                ? LoanSchedule::defaultDeduction($type, (int) $loan->balance_centavos, (int) $loan->amortization_centavos)
                : (int) $existing->amount_centavos;
            $note = $existing?->note;
            if ($amount !== $default) {
                $note = trim((string) ($item['reason'] ?? ''));
                if ($note === '') {
                    throw PayrollErrors::field("loans.{$i}.reason", 'Give a reason for changing this deduction.');
                }
            }
            $lines[$type->isSavings() ? LineKind::Savings->value : LineKind::Loan->value][] = [
                'code' => $type->code(), 'label' => $type->label(), 'amount_centavos' => $amount, 'loan_id' => $loan->id, 'note' => $note,
            ];
        }
        EntryLines::replaceEntered($entry, LineKind::Loan, $lines[LineKind::Loan->value]);
        EntryLines::replaceEntered($entry, LineKind::Savings, $lines[LineKind::Savings->value]);
    }

    /** @param list<array{code: string, amount_centavos: int, note?: string|null}> $items */
    private function replaceOthers(EntryRecord $entry, array $items): void
    {
        $lines = [];
        foreach (array_values($items) as $item) {
            $n = (int) substr($item['code'], -1);
            $lines[] = [
                'code' => $item['code'], 'label' => (string) $this->settings->get('payroll', "other_deduction_label_{$n}"),
                'amount_centavos' => (int) $item['amount_centavos'], 'note' => self::clean($item['note'] ?? null),
            ];
        }
        EntryLines::replaceEntered($entry, LineKind::Other, $lines);
    }

    /** @param list<array{label: string, amount_centavos: int, reference_entry_id?: string|null, note?: string|null}> $items */
    private function replaceAdjustments(EntryRecord $entry, array $items): void
    {
        $lines = [];
        foreach (array_values($items) as $i => $item) {
            $reference = $item['reference_entry_id'] ?? null;
            if ($reference !== null) {
                $released = EntryRecord::query()->from('pay_entries as e')->join('pay_runs as r', 'r.id', '=', 'e.run_id')
                    ->where('e.ulid', $reference)->where('e.employee_ulid', $entry->employee_ulid)->where('r.status', RunStatus::Released->value)->exists();
                if (! $released) {
                    throw PayrollErrors::field("adjustments.{$i}.reference_entry_id", "Choose one of this employee's released pay entries.");
                }
            }
            $lines[] = [
                'code' => 'ADJUSTMENT', 'label' => trim($item['label']), 'amount_centavos' => (int) $item['amount_centavos'],
                'reference_entry_ulid' => $reference, 'note' => self::clean($item['note'] ?? null),
            ];
        }
        EntryLines::replaceEntered($entry, LineKind::Adjustment, $lines);
    }

    private static function clean(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : $note;
    }

    /** @return array<string, mixed> */
    private function snapshot(EntryRecord $entry): array
    {
        $snapshot = [];
        foreach ([...array_keys(self::RATES), ...self::HOURS] as $field) {
            $snapshot[$field] = (int) $entry->getAttribute($field);
        }
        $lines = EntryLineRecord::query()->where('entry_id', $entry->id)
            ->whereIn('kind', [LineKind::Loan->value, LineKind::Savings->value, LineKind::Other->value, LineKind::Adjustment->value])
            ->orderBy('sort')->get(['kind', 'code', 'amount_centavos']);
        $snapshot['lines'] = $lines->map(fn (EntryLineRecord $l) => $l->kind.':'.$l->code.':'.$l->amount_centavos)->all();

        return $snapshot;
    }
}
