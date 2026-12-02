<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Illuminate\Support\Facades\DB;
use Modules\Sales\Domain\CashLedger;
use Modules\Sales\Infrastructure\Persistence\ShiftRecord;

/**
 * X- and Z-reading figures for a shift (spec 09 §4): receipts, gross, discounts by type, net, VAT, payments by
 * method, voids, refunds and the cash ledger. Voided sales are counted only under voids.
 */
final class ReadingBuilder
{
    /** @return array<string, mixed> */
    public static function build(ShiftRecord $shift): array
    {
        $sales = DB::table('pos_sales')->where('shift_id', $shift->id);
        $receipts = (clone $sales)->selectRaw('COUNT(*) AS n, MIN(receipt_no) AS first_no, MAX(receipt_no) AS last_no')->first();
        $kept = (clone $sales)->where('status', '<>', 'voided')->selectRaw(
            'COUNT(*) AS n, COALESCE(SUM(total_qty),0) AS qty, COALESCE(SUM(gross_total_centavos),0) AS gross, COALESCE(SUM(discount_total_centavos),0) AS discount,
             COALESCE(SUM(amount_due_centavos),0) AS net, COALESCE(SUM(vatable_sales_centavos),0) AS vatable, COALESCE(SUM(vat_amount_centavos),0) AS vat,
             COALESCE(SUM(vat_exempt_sales_centavos),0) AS exempt'
        )->first();
        $voids = (clone $sales)->where('status', 'voided')->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount_due_centavos),0) AS amount')->first();
        $discounts = DB::table('pos_sale_lines as l')->join('pos_sales as s', 's.id', '=', 'l.sale_id')
            ->where('s.shift_id', $shift->id)->where('s.status', '<>', 'voided')->where('l.discount_centavos', '>', 0)
            ->groupBy('l.discount_code', 'l.discount_kind')->orderBy('l.discount_code')
            ->selectRaw('l.discount_code AS code, l.discount_kind AS kind, COUNT(*) AS n, SUM(l.discount_centavos) AS amount')->get();
        $payments = DB::table('pos_payments as p')->join('pos_sales as s', 's.id', '=', 'p.sale_id')
            ->where('s.shift_id', $shift->id)->where('s.status', '<>', 'voided')
            ->groupBy('p.method')->orderBy('p.method')->selectRaw('p.method, COUNT(*) AS n, SUM(p.amount_centavos) AS amount')->get();
        $refunds = DB::table('pos_refunds')->where('shift_id', $shift->id)->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount_centavos),0) AS amount')->first();

        $ledger = self::ledger($shift);

        return [
            'shift_id' => $shift->ulid,
            'terminal_code' => $shift->terminal_code,
            'cashier_user_ulid' => $shift->cashier_user_ulid,
            'opened_at' => $shift->opened_at,
            'receipts' => ['count' => (int) ($receipts->n ?? 0), 'first' => $receipts->first_no ?? null, 'last' => $receipts->last_no ?? null],
            'sales' => [
                'count' => (int) ($kept->n ?? 0), 'qty' => (int) ($kept->qty ?? 0), 'gross_centavos' => (int) ($kept->gross ?? 0),
                'discount_centavos' => (int) ($kept->discount ?? 0), 'net_centavos' => (int) ($kept->net ?? 0),
            ],
            'vat' => ['vatable_sales_centavos' => (int) ($kept->vatable ?? 0), 'vat_amount_centavos' => (int) ($kept->vat ?? 0), 'vat_exempt_sales_centavos' => (int) ($kept->exempt ?? 0)],
            'discounts' => $discounts->map(fn ($d) => ['code' => $d->code, 'kind' => $d->kind, 'count' => (int) $d->n, 'amount_centavos' => (int) $d->amount])->values()->all(),
            'payments' => $payments->map(fn ($p) => ['method' => $p->method, 'count' => (int) $p->n, 'amount_centavos' => (int) $p->amount])->values()->all(),
            'voids' => ['count' => (int) ($voids->n ?? 0), 'amount_centavos' => (int) ($voids->amount ?? 0)],
            'refunds' => ['count' => (int) ($refunds->n ?? 0), 'amount_centavos' => (int) ($refunds->amount ?? 0)],
            'cash' => ['opening_float_centavos' => $shift->opening_float_centavos] + $ledger->sums() + ['expected_centavos' => $ledger->expected()],
        ];
    }

    public static function ledger(ShiftRecord $shift): CashLedger
    {
        $ledger = new CashLedger($shift->opening_float_centavos);
        foreach (DB::table('pos_cash_movements')->where('shift_id', $shift->id)->groupBy('type')->selectRaw('type, SUM(amount_centavos) AS amount')->get() as $row) {
            $ledger->add((string) $row->type, (int) $row->amount);
        }

        return $ledger;
    }
}
