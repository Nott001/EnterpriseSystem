<?php

declare(strict_types=1);

namespace Modules\Sales\Http;

use Modules\Catalog\Contracts\TerminalSummary;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Sales\Application\ReadingBuilder;
use Modules\Sales\Application\SalesTime;
use Modules\Sales\Infrastructure\Persistence\ReadingRecord;
use Modules\Sales\Infrastructure\Persistence\SaleRecord;
use Modules\Sales\Infrastructure\Persistence\ShiftRecord;

/** The JSON shapes of the POS API (spec 09 §7). Times are ISO 8601 UTC. */
final readonly class SalesPresenter
{
    public function __construct(private UserDirectory $users) {}

    /** @return array<string, mixed> */
    public function terminal(TerminalSummary $t): array
    {
        return ['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'location' => $t->location];
    }

    /** @return array<string, mixed> */
    public function shift(ShiftRecord $shift, bool $withLedger = false): array
    {
        $names = $this->users->displayNames(array_values(array_filter([$shift->cashier_user_ulid, $shift->closed_by, $shift->variance_authorized_by])));
        $person = fn (?string $ulid) => $ulid === null ? null : ['id' => $ulid, 'display_name' => $names[$ulid] ?? null];
        $out = [
            'id' => $shift->ulid,
            'terminal' => ['id' => $shift->terminal_ulid, 'code' => $shift->terminal_code],
            'cashier' => $person($shift->cashier_user_ulid),
            'status' => $shift->status,
            'opened_at' => self::iso($shift->opened_at),
            'opening_float_centavos' => $shift->opening_float_centavos,
            'closed_at' => $shift->closed_at === null ? null : self::iso($shift->closed_at),
            'closed_by' => $person($shift->closed_by),
            'expected_cash_centavos' => $shift->expected_cash_centavos,
            'counted_cash_centavos' => $shift->counted_cash_centavos,
            'variance_centavos' => $shift->variance_centavos,
            'variance_note' => $shift->variance_note,
            'variance_authorized_by' => $person($shift->variance_authorized_by),
        ];
        if ($withLedger) {
            $ledger = ReadingBuilder::ledger($shift);
            $out['cash'] = ['opening_float_centavos' => $shift->opening_float_centavos] + $ledger->sums() + ['expected_centavos' => $ledger->expected()];
        }

        return $out;
    }

    /**
     * A row of the sale search.
     *
     * @return array<string, mixed>
     */
    public function saleSummary(SaleRecord $sale): array
    {
        return [
            'id' => $sale->ulid, 'receipt_no' => $sale->receipt_no, 'terminal_code' => $sale->terminal_code, 'cashier_name' => $sale->cashier_name,
            'profile_name' => $sale->profile_name, 'status' => $sale->status, 'completed_at' => self::iso($sale->completed_at),
            'total_qty' => $sale->total_qty, 'amount_due_centavos' => $sale->amount_due_centavos,
        ];
    }

    /** @return array<string, mixed> */
    public function reading(ReadingRecord $reading): array
    {
        $names = $this->users->displayNames([(string) ($reading->data['cashier_user_ulid'] ?? ''), $reading->generated_by]);

        return [
            'id' => $reading->ulid,
            'type' => $reading->type,
            'generated_at' => self::iso($reading->generated_at),
            'generated_by' => ['id' => $reading->generated_by, 'display_name' => $names[$reading->generated_by] ?? null],
            'cashier_name' => $names[(string) ($reading->data['cashier_user_ulid'] ?? '')] ?? null,
            'data' => $reading->data,
        ];
    }

    public static function iso(string $utc): string
    {
        return SalesTime::iso($utc);
    }
}
