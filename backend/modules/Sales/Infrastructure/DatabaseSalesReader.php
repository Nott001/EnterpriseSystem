<?php

declare(strict_types=1);

namespace Modules\Sales\Infrastructure;

use Illuminate\Support\Facades\DB;
use Modules\Sales\Application\SalesTime;
use Modules\Sales\Contracts\SalesReader;
use Modules\Sales\Contracts\SaleView;
use Modules\Sales\Contracts\ShiftView;
use Modules\Sales\Infrastructure\Persistence\ReadingRecord;
use Modules\Sales\Infrastructure\Persistence\SaleRecord;
use Modules\Sales\Infrastructure\Persistence\ShiftRecord;

final class DatabaseSalesReader implements SalesReader
{
    private const MAX_LIMIT = 1000;

    public function sale(string $saleUlid): ?SaleView
    {
        $sale = SaleRecord::query()->where('ulid', $saleUlid)->first();

        return $sale === null ? null : $this->views([$sale])[0];
    }

    public function sales(string $fromUtc, string $toUtc, ?string $after = null, int $limit = 200): array
    {
        $query = SaleRecord::query()->where('completed_at', '>=', self::utc($fromUtc))->where('completed_at', '<', self::utc($toUtc));
        if ($after !== null) {
            $query->where('ulid', '>', $after);
        }

        return $this->views(array_values($query->orderBy('ulid')->limit(self::limit($limit))->get()->all()));
    }

    public function refunds(string $fromUtc, string $toUtc, ?string $after = null, int $limit = 200): array
    {
        $query = DB::table('pos_refunds as r')->join('pos_sales as s', 's.id', '=', 'r.sale_id')->join('pos_shifts as sh', 'sh.id', '=', 'r.shift_id')
            ->where('r.refunded_at', '>=', self::utc($fromUtc))->where('r.refunded_at', '<', self::utc($toUtc));
        if ($after !== null) {
            $query->where('r.ulid', '>', $after);
        }
        $rows = $query->orderBy('r.ulid')->limit(self::limit($limit))->get(['r.id', 'r.ulid', 's.ulid as sale_ulid', 'sh.ulid as shift_ulid', 'r.method', 'r.amount_centavos', 'r.refunded_at']);
        $lines = DB::table('pos_refund_lines as rl')->join('pos_sale_lines as l', 'l.id', '=', 'rl.sale_line_id')
            ->whereIn('rl.refund_id', $rows->pluck('id')->all() ?: [0])->orderBy('l.line_no')
            ->get(['rl.refund_id', 'l.line_no', 'rl.qty', 'rl.amount_centavos'])->groupBy('refund_id');

        return array_values($rows->map(fn ($r) => [
            'id' => (string) $r->ulid, 'sale_id' => (string) $r->sale_ulid, 'shift_id' => (string) $r->shift_ulid, 'method' => (string) $r->method,
            'amount_centavos' => (int) $r->amount_centavos, 'refunded_at' => SalesTime::iso((string) $r->refunded_at),
            'lines' => array_values(($lines[$r->id] ?? collect())->map(fn ($l) => ['line_no' => (int) $l->line_no, 'qty' => (int) $l->qty, 'amount_centavos' => (int) $l->amount_centavos])->all()),
        ])->all());
    }

    public function shift(string $shiftUlid): ?ShiftView
    {
        $shift = ShiftRecord::query()->where('ulid', $shiftUlid)->first();

        return $shift === null ? null : $this->shiftViews([$shift])[0];
    }

    public function shifts(string $fromUtc, string $toUtc, ?string $after = null, int $limit = 200): array
    {
        $query = ShiftRecord::query()->where('opened_at', '>=', self::utc($fromUtc))->where('opened_at', '<', self::utc($toUtc));
        if ($after !== null) {
            $query->where('ulid', '>', $after);
        }

        return $this->shiftViews(array_values($query->orderBy('ulid')->limit(self::limit($limit))->get()->all()));
    }

    /**
     * @param  list<SaleRecord>  $sales
     * @return list<SaleView>
     */
    private function views(array $sales): array
    {
        $ids = array_map(fn (SaleRecord $s) => $s->id, $sales) ?: [0];
        $lines = DB::table('pos_sale_lines')->whereIn('sale_id', $ids)->orderBy('line_no')->get()->groupBy('sale_id');
        $payments = DB::table('pos_payments')->whereIn('sale_id', $ids)->orderBy('id')->get(['sale_id', 'method', 'amount_centavos', 'provider', 'card_brand'])->groupBy('sale_id');
        $shifts = DB::table('pos_shifts')->whereIn('id', array_map(fn (SaleRecord $s) => $s->shift_id, $sales) ?: [0])->pluck('ulid', 'id');

        return array_map(fn (SaleRecord $s) => new SaleView(
            $s->ulid, $s->receipt_no, $s->terminal_ulid, $s->terminal_code, (string) $shifts[$s->shift_id], $s->cashier_user_ulid, $s->cashier_name,
            $s->profile_ulid, $s->profile_name, $s->profile_version, $s->tax_mode, $s->vat_ppm, $s->status, SalesTime::iso($s->completed_at),
            $s->voided_at === null ? null : SalesTime::iso($s->voided_at),
            [
                'total_qty' => $s->total_qty, 'gross_total_centavos' => $s->gross_total_centavos, 'discount_total_centavos' => $s->discount_total_centavos,
                'amount_due_centavos' => $s->amount_due_centavos, 'vatable_sales_centavos' => $s->vatable_sales_centavos, 'vat_amount_centavos' => $s->vat_amount_centavos,
                'vat_exempt_sales_centavos' => $s->vat_exempt_sales_centavos, 'paid_total_centavos' => $s->paid_total_centavos, 'change_centavos' => $s->change_centavos,
            ],
            array_values(($lines[$s->id] ?? collect())->map(fn ($l) => [
                'line_no' => (int) $l->line_no, 'product_ulid' => (string) $l->product_ulid, 'sku' => (string) $l->sku, 'name' => (string) $l->name,
                'page_name' => $l->page_name === null ? null : (string) $l->page_name, 'qty' => (int) $l->qty, 'refunded_qty' => (int) $l->refunded_qty,
                'unit_price_centavos' => (int) $l->unit_price_centavos, 'line_gross_centavos' => (int) $l->line_gross_centavos,
                'discount_code' => $l->discount_code === null ? null : (string) $l->discount_code, 'discount_kind' => (string) $l->discount_kind,
                'discount_centavos' => (int) $l->discount_centavos, 'line_net_centavos' => (int) $l->line_net_centavos, 'vat_exempt' => (bool) $l->vat_exempt,
            ])->all()),
            array_values(($payments[$s->id] ?? collect())->map(fn ($p) => [
                'method' => (string) $p->method, 'amount_centavos' => (int) $p->amount_centavos,
                'provider' => $p->provider === null ? null : (string) $p->provider, 'card_brand' => $p->card_brand === null ? null : (string) $p->card_brand,
            ])->all()),
        ), $sales);
    }

    /**
     * @param  list<ShiftRecord>  $shifts
     * @return list<ShiftView>
     */
    private function shiftViews(array $shifts): array
    {
        $readings = ReadingRecord::query()->whereIn('shift_id', array_map(fn (ShiftRecord $s) => $s->id, $shifts) ?: [0])->orderBy('id')->get()->groupBy('shift_id');

        return array_map(fn (ShiftRecord $s) => new ShiftView(
            $s->ulid, $s->terminal_ulid, $s->terminal_code, $s->cashier_user_ulid, $s->status, SalesTime::iso($s->opened_at), $s->opening_float_centavos,
            $s->closed_at === null ? null : SalesTime::iso($s->closed_at), $s->expected_cash_centavos, $s->counted_cash_centavos, $s->variance_centavos,
            array_values(($readings[$s->id] ?? collect())->map(fn (ReadingRecord $r) => [
                'id' => $r->ulid, 'type' => $r->type, 'generated_at' => SalesTime::iso($r->generated_at), 'generated_by' => $r->generated_by, 'data' => $r->data,
            ])->all()),
        ), $shifts);
    }

    private static function utc(string $iso): string
    {
        return (new \DateTimeImmutable($iso))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private static function limit(int $limit): int
    {
        return max(1, min(self::MAX_LIMIT, $limit));
    }
}
