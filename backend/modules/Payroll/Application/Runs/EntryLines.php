<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Runs;

use Modules\Payroll\Domain\Engine\InputLine;
use Modules\Payroll\Domain\Engine\LineKind;
use Modules\Payroll\Domain\Engine\PayInputs;
use Modules\Payroll\Domain\Engine\PayLine;
use Modules\Payroll\Domain\Runs\LineOrder;
use Modules\Payroll\Infrastructure\Persistence\EntryLineRecord;
use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\LoanRecord;

/** Reads and writes an entry's lines, and turns an entry into engine inputs (ADR 034 item 4). */
final class EntryLines
{
    /** @return list<EntryLineRecord> */
    public static function of(EntryRecord $entry): array
    {
        return array_values(EntryLineRecord::query()->where('entry_id', $entry->id)->orderBy('sort')->orderBy('id')->get()->all());
    }

    /**
     * Engine inputs: the entry's rates and hours plus the lines people entered.
     *
     * @param  list<EntryLineRecord>  $lines
     */
    public static function inputs(EntryRecord $entry, array $lines): PayInputs
    {
        $loanUlids = self::loanUlids($lines);
        $byKind = ['adjustment' => [], 'loan' => [], 'savings' => [], 'other' => []];
        foreach ($lines as $line) {
            if (! array_key_exists($line->kind, $byKind)) {
                continue;
            }
            $byKind[$line->kind][] = new InputLine(
                $line->code, $line->label, (int) $line->amount_centavos,
                $line->loan_id === null ? null : ($loanUlids[$line->loan_id] ?? null),
                $line->reference_entry_ulid, $line->note,
            );
        }

        return new PayInputs(
            basicRateCentavos: (int) $entry->basic_rate_centavos, basicHoursX100: (int) $entry->basic_hours_x100,
            honorariumRateCentavos: (int) $entry->honorarium_rate_centavos, honorariumHoursX100: (int) $entry->honorarium_hours_x100,
            otherRateCentavos: (int) $entry->other_rate_centavos, otherHoursX100: (int) $entry->other_hours_x100,
            adjustments: $byKind['adjustment'], loans: $byKind['loan'], savings: $byKind['savings'], otherDeductions: $byKind['other'],
        );
    }

    /**
     * Replaces the computed lines (earning, contribution, tax) with the engine's, keeping each earning line's note
     * (a rate-change reason). Lines people entered are never touched.
     *
     * @param  list<PayLine>  $resultLines
     */
    public static function replaceComputed(EntryRecord $entry, array $resultLines): void
    {
        $computedKinds = [LineKind::Earning->value, LineKind::Contribution->value, LineKind::Tax->value];
        $notes = EntryLineRecord::query()->where('entry_id', $entry->id)->where('kind', LineKind::Earning->value)
            ->whereNotNull('note')->pluck('note', 'code')->all();
        EntryLineRecord::query()->where('entry_id', $entry->id)->whereIn('kind', $computedKinds)->delete();

        $rows = [];
        $index = [];
        foreach ($resultLines as $line) {
            if (! $line->kind->isComputed()) {
                continue;
            }
            $i = $index[$line->kind->value] = ($index[$line->kind->value] ?? -1) + 1;
            $rows[] = [
                'entry_id' => $entry->id, 'kind' => $line->kind->value, 'code' => $line->code, 'label' => $line->label,
                'quantity_x100' => $line->quantityX100, 'rate_centavos' => $line->rateCentavos, 'amount_centavos' => $line->amountCentavos,
                'loan_id' => null, 'reference_entry_ulid' => null,
                'note' => $line->kind === LineKind::Earning ? ($notes[$line->code] ?? null) : null,
                'sort' => LineOrder::sort($line->kind, $i),
            ];
        }
        EntryLineRecord::query()->insert($rows);
    }

    /**
     * Replaces the entered lines of one kind.
     *
     * @param  list<array{code: string, label: string, amount_centavos: int, loan_id?: int|null, reference_entry_ulid?: string|null, note?: string|null}>  $lines
     */
    public static function replaceEntered(EntryRecord $entry, LineKind $kind, array $lines): void
    {
        EntryLineRecord::query()->where('entry_id', $entry->id)->where('kind', $kind->value)->delete();
        $rows = [];
        foreach (array_values($lines) as $i => $line) {
            $rows[] = [
                'entry_id' => $entry->id, 'kind' => $kind->value, 'code' => $line['code'], 'label' => $line['label'],
                'quantity_x100' => null, 'rate_centavos' => null, 'amount_centavos' => $line['amount_centavos'],
                'loan_id' => $line['loan_id'] ?? null, 'reference_entry_ulid' => $line['reference_entry_ulid'] ?? null,
                'note' => $line['note'] ?? null, 'sort' => LineOrder::sort($kind, $i),
            ];
        }
        if ($rows !== []) {
            EntryLineRecord::query()->insert($rows);
        }
    }

    /** Sets (or clears) the note on an earning line, creating a placeholder line that compute fills in. */
    public static function noteEarning(EntryRecord $entry, string $code, string $label, string $note): void
    {
        $updated = EntryLineRecord::query()->where('entry_id', $entry->id)->where('kind', LineKind::Earning->value)->where('code', $code)->update(['note' => $note]);
        if ($updated === 0) {
            $sort = ['BASIC' => 0, 'HONORARIUM' => 1, 'OTHER_INCOME' => 2][$code] ?? 0;
            EntryLineRecord::query()->insert([
                'entry_id' => $entry->id, 'kind' => LineKind::Earning->value, 'code' => $code, 'label' => $label, 'quantity_x100' => null,
                'rate_centavos' => null, 'amount_centavos' => 0, 'loan_id' => null, 'reference_entry_ulid' => null, 'note' => $note,
                'sort' => LineOrder::sort(LineKind::Earning, $sort),
            ]);
        }
    }

    /**
     * @param  list<EntryLineRecord>  $lines
     * @return array<int, string> loan id => ULID
     */
    public static function loanUlids(array $lines): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (EntryLineRecord $l) => $l->loan_id, $lines))));

        return $ids === [] ? [] : LoanRecord::query()->whereIn('id', $ids)->pluck('ulid', 'id')->all();
    }
}
