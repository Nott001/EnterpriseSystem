<?php

declare(strict_types=1);

namespace Modules\Sales\Infrastructure;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Application\SalesTime;
use Modules\Sales\Contracts\SalesPage;
use Modules\Sales\Contracts\SalesQuery;
use Modules\Sales\Contracts\SalesReader;
use Modules\Sales\Contracts\SaleView;
use Modules\Sales\Contracts\ShiftView;
use Modules\Sales\Infrastructure\Persistence\ReadingRecord;
use Modules\Sales\Infrastructure\Persistence\SaleRecord;
use Modules\Sales\Infrastructure\Persistence\ShiftRecord;

/** SalesReader over the pos_ tables. Report queries (spec 11, ADR 035 item 9) page in SQL and total the whole filtered set. */
final class DatabaseSalesReader implements SalesReader
{
    private const MAX_LIMIT = 1000;

    private const MAX_PAGE_SIZE = 100;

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
        $query = $this->refundQuery()->where('r.refunded_at', '>=', self::utc($fromUtc))->where('r.refunded_at', '<', self::utc($toUtc));
        if ($after !== null) {
            $query->where('r.ulid', '>', $after);
        }

        return $this->refundRows($query->orderBy('r.ulid')->limit(self::limit($limit)));
    }

    public function refund(string $refundUlid): ?array
    {
        return $this->refundRows($this->refundQuery()->where('r.ulid', $refundUlid))[0] ?? null;
    }

    public function totals(string $fromUtc, string $toUtc): array
    {
        $sales = self::sums(DB::table('pos_sales')->where('completed_at', '>=', self::utc($fromUtc))->where('completed_at', '<', self::utc($toUtc))
            ->selectRaw("SUM(status <> 'voided') AS n, SUM(status = 'voided') AS v,
                COALESCE(SUM(CASE WHEN status <> 'voided' THEN gross_total_centavos END), 0) AS gross,
                COALESCE(SUM(CASE WHEN status <> 'voided' THEN discount_total_centavos END), 0) AS discount,
                COALESCE(SUM(CASE WHEN status <> 'voided' THEN amount_due_centavos END), 0) AS net"));
        $refunds = self::sums(DB::table('pos_refunds')->where('refunded_at', '>=', self::utc($fromUtc))->where('refunded_at', '<', self::utc($toUtc))
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount_centavos), 0) AS amount'));

        return [
            'sale_count' => (int) ($sales->n ?? 0), 'gross_centavos' => (int) ($sales->gross ?? 0), 'discount_centavos' => (int) ($sales->discount ?? 0),
            'net_centavos' => (int) ($sales->net ?? 0), 'void_count' => (int) ($sales->v ?? 0),
            'refund_count' => (int) ($refunds->n ?? 0), 'refund_centavos' => (int) ($refunds->amount ?? 0),
        ];
    }

    public function openShifts(?array $terminalUlids): array
    {
        $query = ShiftRecord::query()->where('status', 'open')->orderBy('opened_at');
        if ($terminalUlids !== null) {
            $query->whereIn('terminal_ulid', $terminalUlids ?: ['']);
        }

        return $this->shiftViews(array_values($query->limit(self::MAX_LIMIT)->get()->all()), withReadings: false);
    }

    public function transactions(SalesQuery $query): SalesPage
    {
        $totals = ['count' => 0, 'qty' => 0, 'gross_centavos' => 0, 'discount_centavos' => 0, 'net_centavos' => 0];
        if ($query->noTerminals()) {
            return SalesPage::empty($totals);
        }
        $builder = $this->saleScope(DB::table('pos_sales as s'), $query, 's.completed_at');
        if ($query->status !== null) {
            $builder->where('s.status', $query->status);
        }
        if ($query->receiptNo !== null) {
            $builder->where('s.receipt_no', 'like', self::prefix(strtoupper($query->receiptNo)));
        }
        if ($query->productContains !== null) {
            $like = '%'.addcslashes($query->productContains, '\\%_').'%';
            $builder->whereExists(fn (Builder $q) => $q->from('pos_sale_lines as l')->whereColumn('l.sale_id', 's.id')
                ->where(fn (Builder $w) => $w->where('l.name', 'like', $like)->orWhere('l.sku', 'like', $like)));
        }
        if ($query->discountCode !== null) {
            $builder->whereExists(fn (Builder $q) => $q->from('pos_sale_lines as l')->whereColumn('l.sale_id', 's.id')->where('l.discount_code', $query->discountCode));
        }
        $sum = self::sums((clone $builder)->selectRaw('COUNT(*) AS n, COALESCE(SUM(s.total_qty), 0) AS qty, COALESCE(SUM(s.gross_total_centavos), 0) AS gross,
            COALESCE(SUM(s.discount_total_centavos), 0) AS discount, COALESCE(SUM(s.amount_due_centavos), 0) AS net'));
        $totals = ['count' => (int) ($sum->n ?? 0), 'qty' => (int) ($sum->qty ?? 0), 'gross_centavos' => (int) ($sum->gross ?? 0), 'discount_centavos' => (int) ($sum->discount ?? 0), 'net_centavos' => (int) ($sum->net ?? 0)];
        $this->sorted($builder, $query, ['completed_at' => 's.completed_at', 'receipt_no' => 's.receipt_no', 'amount_due_centavos' => 's.amount_due_centavos'], 's.completed_at');
        $rows = $this->paged($builder, $query)->get(['s.id', 's.ulid', 's.receipt_no', 's.completed_at', 's.terminal_ulid', 's.terminal_code', 's.profile_ulid', 's.profile_name',
            's.cashier_user_ulid', 's.cashier_name', 's.total_qty', 's.gross_total_centavos', 's.discount_total_centavos', 's.amount_due_centavos', 's.status']);
        $methods = DB::table('pos_payments')->whereIn('sale_id', $rows->pluck('id')->all() ?: [0])->orderBy('id')->get(['sale_id', 'method'])->groupBy('sale_id');

        return new SalesPage(array_values($rows->map(fn ($r) => [
            'id' => (string) $r->ulid, 'receipt_no' => (string) $r->receipt_no, 'completed_at' => SalesTime::iso((string) $r->completed_at),
            'terminal_id' => (string) $r->terminal_ulid, 'terminal_code' => (string) $r->terminal_code, 'profile_id' => (string) $r->profile_ulid,
            'profile_name' => (string) $r->profile_name, 'cashier_id' => (string) $r->cashier_user_ulid, 'cashier_name' => (string) $r->cashier_name,
            'qty' => (int) ($r->total_qty ?? 0), 'gross_centavos' => (int) ($r->gross_total_centavos ?? 0), 'discount_centavos' => (int) ($r->discount_total_centavos ?? 0),
            'net_centavos' => (int) ($r->amount_due_centavos ?? 0), 'payment_methods' => array_values(array_unique(($methods[$r->id] ?? collect())->pluck('method')->map(fn ($m) => (string) $m)->all())),
            'status' => (string) $r->status,
        ])->all()), $totals['count'], $totals);
    }

    public function voidsAndRefunds(SalesQuery $query): SalesPage
    {
        $totals = ['void_count' => 0, 'void_centavos' => 0, 'refund_count' => 0, 'refund_centavos' => 0];
        if ($query->noTerminals()) {
            return SalesPage::empty($totals);
        }
        $voids = $this->saleScope(DB::table('pos_sales as s'), $query, 's.voided_at')->where('s.status', 'voided')
            ->selectRaw("'void' AS kind, s.ulid AS id, s.ulid AS sale_ulid, s.receipt_no, s.voided_at AS occurred_at, s.terminal_code, s.cashier_user_ulid, s.cashier_name,
                s.amount_due_centavos AS amount_centavos, NULL AS method, s.void_reason AS reason, s.void_authorized_by AS authorized_by");
        $refunds = DB::table('pos_refunds as r')->join('pos_sales as s', 's.id', '=', 'r.sale_id');
        $this->saleScope($refunds, $query, 'r.refunded_at')
            ->selectRaw("'refund' AS kind, r.ulid AS id, s.ulid AS sale_ulid, s.receipt_no, r.refunded_at AS occurred_at, s.terminal_code, s.cashier_user_ulid, s.cashier_name,
                r.amount_centavos, r.method, r.reason, r.authorized_by");
        $v = self::sums(DB::query()->fromSub($voids, 'v')->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount_centavos), 0) AS amount'));
        $r = self::sums(DB::query()->fromSub($refunds, 'r')->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount_centavos), 0) AS amount'));
        $totals = ['void_count' => (int) ($v->n ?? 0), 'void_centavos' => (int) ($v->amount ?? 0), 'refund_count' => (int) ($r->n ?? 0), 'refund_centavos' => (int) ($r->amount ?? 0)];
        $union = DB::query()->fromSub($voids->unionAll($refunds), 'u');
        $this->sorted($union, $query, ['occurred_at' => 'occurred_at', 'amount_centavos' => 'amount_centavos', 'receipt_no' => 'receipt_no'], 'occurred_at', 'id');
        $rows = $this->paged($union, $query)->get();

        return new SalesPage(array_values($rows->map(fn ($x) => [
            'kind' => (string) $x->kind, 'id' => (string) $x->id, 'sale_id' => (string) $x->sale_ulid, 'receipt_no' => (string) $x->receipt_no,
            'occurred_at' => SalesTime::iso((string) $x->occurred_at), 'terminal_code' => (string) $x->terminal_code, 'cashier_id' => (string) $x->cashier_user_ulid,
            'cashier_name' => (string) $x->cashier_name, 'amount_centavos' => (int) $x->amount_centavos, 'method' => $x->method === null ? null : (string) $x->method,
            'reason' => $x->reason === null ? null : (string) $x->reason, 'authorized_by' => $x->authorized_by === null ? null : (string) $x->authorized_by,
        ])->all()), $totals['void_count'] + $totals['refund_count'], $totals);
    }

    public function readings(SalesQuery $query): SalesPage
    {
        $totals = ['count' => 0, 'variance_centavos' => 0];
        if ($query->noTerminals()) {
            return SalesPage::empty($totals);
        }
        $builder = DB::table('pos_readings as r')->join('pos_shifts as sh', 'sh.id', '=', 'r.shift_id')
            ->where('r.generated_at', '>=', self::utc($query->fromUtc))->where('r.generated_at', '<', self::utc($query->toUtc));
        if ($query->terminalUlids !== null) {
            $builder->whereIn('sh.terminal_ulid', $query->terminalUlids);
        }
        if ($query->cashierUserUlid !== null) {
            $builder->where('sh.cashier_user_ulid', $query->cashierUserUlid);
        }
        if ($query->status !== null) {
            $builder->where('r.type', $query->status);
        }
        $sum = self::sums((clone $builder)->selectRaw("COUNT(*) AS n, COALESCE(SUM(CASE WHEN r.type = 'Z' THEN sh.variance_centavos END), 0) AS variance"));
        $totals = ['count' => (int) ($sum->n ?? 0), 'variance_centavos' => (int) ($sum->variance ?? 0)];
        $this->sorted($builder, $query, ['generated_at' => 'r.generated_at'], 'r.generated_at', 'r.id');
        $rows = $this->paged($builder, $query)->get(['r.ulid', 'r.type', 'r.generated_at', 'r.generated_by', 'r.data', 'sh.ulid as shift_ulid', 'sh.terminal_code',
            'sh.cashier_user_ulid', 'sh.opened_at', 'sh.closed_at', 'sh.expected_cash_centavos', 'sh.counted_cash_centavos', 'sh.variance_centavos']);

        return new SalesPage(array_values($rows->map(function ($x): array {
            /** @var array<string, mixed> $data */
            $data = json_decode((string) $x->data, true) ?: [];
            $sales = is_array($data['sales'] ?? null) ? $data['sales'] : [];

            return [
                'id' => (string) $x->ulid, 'type' => (string) $x->type, 'generated_at' => SalesTime::iso((string) $x->generated_at), 'generated_by' => (string) $x->generated_by,
                'shift_id' => (string) $x->shift_ulid, 'terminal_code' => (string) $x->terminal_code, 'cashier_id' => (string) $x->cashier_user_ulid,
                'opened_at' => SalesTime::iso((string) $x->opened_at), 'closed_at' => $x->closed_at === null ? null : SalesTime::iso((string) $x->closed_at),
                'sale_count' => (int) ($sales['count'] ?? 0), 'net_centavos' => (int) ($sales['net_centavos'] ?? 0),
                'expected_cash_centavos' => $x->expected_cash_centavos === null ? null : (int) $x->expected_cash_centavos,
                'counted_cash_centavos' => $x->counted_cash_centavos === null ? null : (int) $x->counted_cash_centavos,
                'variance_centavos' => $x->type === 'Z' && $x->variance_centavos !== null ? (int) $x->variance_centavos : null,
            ];
        })->all()), $totals['count'], $totals);
    }

    public function paymentReferences(SalesQuery $query): SalesPage
    {
        $totals = ['count' => 0, 'amount_centavos' => 0];
        if ($query->noTerminals()) {
            return SalesPage::empty($totals);
        }
        $builder = $this->saleScope(DB::table('pos_payments as p')->join('pos_sales as s', 's.id', '=', 'p.sale_id'), $query, 's.completed_at')
            ->where('s.status', '<>', 'voided');
        if ($query->method !== null) {
            $builder->where('p.method', $query->method);
        }
        $sum = self::sums((clone $builder)->selectRaw('COUNT(*) AS n, COALESCE(SUM(p.amount_centavos), 0) AS amount'));
        $totals = ['count' => (int) ($sum->n ?? 0), 'amount_centavos' => (int) ($sum->amount ?? 0)];
        $this->sorted($builder, $query, ['completed_at' => 's.completed_at', 'amount_centavos' => 'p.amount_centavos'], 's.completed_at', 'p.id');
        $rows = $this->paged($builder, $query)->get(['s.ulid', 's.receipt_no', 's.completed_at', 's.terminal_code', 'p.method', 'p.provider', 'p.reference_no', 'p.card_brand', 'p.card_last4', 'p.amount_centavos']);

        return new SalesPage(array_values($rows->map(fn ($x) => [
            'sale_id' => (string) $x->ulid, 'receipt_no' => (string) $x->receipt_no, 'completed_at' => SalesTime::iso((string) $x->completed_at),
            'terminal_code' => (string) $x->terminal_code, 'method' => (string) $x->method, 'provider' => $x->provider === null ? null : (string) $x->provider,
            'reference_no' => $x->reference_no === null ? null : (string) $x->reference_no, 'card_brand' => $x->card_brand === null ? null : (string) $x->card_brand,
            'card_last4' => $x->card_last4 === null ? null : (string) $x->card_last4, 'amount_centavos' => (int) $x->amount_centavos,
        ])->all()), $totals['count'], $totals);
    }

    public function discountLines(SalesQuery $query, bool $revealReferences): SalesPage
    {
        $totals = ['line_count' => 0, 'discount_centavos' => 0, 'vat_exempt_centavos' => 0];
        if ($query->noTerminals()) {
            return SalesPage::empty($totals);
        }
        $builder = $this->saleScope(DB::table('pos_sale_lines as l')->join('pos_sales as s', 's.id', '=', 'l.sale_id'), $query, 's.completed_at')
            ->where('s.status', '<>', 'voided')->whereNotNull('l.discount_code')->where('l.discount_centavos', '>', 0);
        if ($query->discountCode !== null) {
            $builder->where('l.discount_code', $query->discountCode);
        }
        $sum = self::sums((clone $builder)->selectRaw('COUNT(*) AS n, COALESCE(SUM(l.discount_centavos), 0) AS discount,
            COALESCE(SUM(CASE WHEN l.vat_exempt = 1 THEN l.line_net_centavos END), 0) AS exempt'));
        $totals = ['line_count' => (int) ($sum->n ?? 0), 'discount_centavos' => (int) ($sum->discount ?? 0), 'vat_exempt_centavos' => (int) ($sum->exempt ?? 0)];
        $this->sorted($builder, $query, ['completed_at' => 's.completed_at', 'discount_centavos' => 'l.discount_centavos'], 's.completed_at', 'l.id');
        $rows = $this->paged($builder, $query)->get(['s.ulid', 's.receipt_no', 's.completed_at', 's.terminal_code', 'l.line_no', 'l.sku', 'l.name', 'l.qty',
            'l.discount_code', 'l.discount_kind', 'l.line_gross_centavos', 'l.discount_centavos', 'l.line_net_centavos', 'l.vat_exempt', 'l.discount_reference_enc']);

        return new SalesPage(array_values($rows->map(fn ($x) => [
            'sale_id' => (string) $x->ulid, 'receipt_no' => (string) $x->receipt_no, 'completed_at' => SalesTime::iso((string) $x->completed_at),
            'terminal_code' => (string) $x->terminal_code, 'line_no' => (int) $x->line_no, 'sku' => (string) $x->sku, 'name' => (string) $x->name, 'qty' => (int) $x->qty,
            'discount_code' => (string) $x->discount_code, 'discount_kind' => (string) $x->discount_kind, 'gross_centavos' => (int) $x->line_gross_centavos,
            'discount_centavos' => (int) $x->discount_centavos, 'net_centavos' => (int) $x->line_net_centavos, 'vat_exempt' => (bool) $x->vat_exempt,
            'reference' => self::reference($x->discount_reference_enc === null ? null : (string) $x->discount_reference_enc, $revealReferences),
        ])->all()), $totals['line_count'], $totals);
    }

    public function hourly(string $fromUtc, string $toUtc, ?array $terminalUlids, string $timezone): array
    {
        if ($terminalUlids === []) {
            return [];
        }
        // The zone's offset at the start of the range. Asia/Manila has no daylight saving, so one offset fits the range.
        $offset = (new \DateTimeZone($timezone))->getOffset(new \DateTimeImmutable($fromUtc));
        $builder = DB::table('pos_sales')->where('completed_at', '>=', self::utc($fromUtc))->where('completed_at', '<', self::utc($toUtc))->where('status', '<>', 'voided');
        if ($terminalUlids !== null) {
            $builder->whereIn('terminal_ulid', $terminalUlids);
        }
        $rows = $builder->selectRaw('WEEKDAY(DATE_ADD(completed_at, INTERVAL ? SECOND)) + 1 AS weekday, HOUR(DATE_ADD(completed_at, INTERVAL ? SECOND)) AS hour, COUNT(*) AS n, SUM(amount_due_centavos) AS net', [$offset, $offset])
            ->groupByRaw('1, 2')->orderByRaw('1, 2')->get();

        return array_values($rows->map(fn ($r) => ['weekday' => (int) ($r->weekday ?? 0), 'hour' => (int) ($r->hour ?? 0), 'sale_count' => (int) ($r->n ?? 0), 'net_centavos' => (int) ($r->net ?? 0)])->all());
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
    private function shiftViews(array $shifts, bool $withReadings = true): array
    {
        $readings = $withReadings
            ? ReadingRecord::query()->whereIn('shift_id', array_map(fn (ShiftRecord $s) => $s->id, $shifts) ?: [0])->orderBy('id')->get()->groupBy('shift_id')
            : collect();

        return array_map(fn (ShiftRecord $s) => new ShiftView(
            $s->ulid, $s->terminal_ulid, $s->terminal_code, $s->cashier_user_ulid, $s->status, SalesTime::iso($s->opened_at), $s->opening_float_centavos,
            $s->closed_at === null ? null : SalesTime::iso($s->closed_at), $s->expected_cash_centavos, $s->counted_cash_centavos, $s->variance_centavos,
            array_values(($readings[$s->id] ?? collect())->map(fn (ReadingRecord $r) => [
                'id' => $r->ulid, 'type' => $r->type, 'generated_at' => SalesTime::iso($r->generated_at), 'generated_by' => $r->generated_by, 'data' => $r->data,
            ])->all()),
        ), $shifts);
    }

    /** The single row of an aggregate query; every column the caller reads is set, null sums as 0 by the caller's casts. */
    private static function sums(Builder $query): \stdClass
    {
        return $query->first() ?? new \stdClass;
    }

    private function refundQuery(): Builder
    {
        return DB::table('pos_refunds as r')->join('pos_sales as s', 's.id', '=', 'r.sale_id')->join('pos_shifts as sh', 'sh.id', '=', 'r.shift_id');
    }

    /** @return list<array{id: string, sale_id: string, shift_id: string, method: string, amount_centavos: int, refunded_at: string, lines: list<array{line_no: int, qty: int, amount_centavos: int}>}> */
    private function refundRows(Builder $query): array
    {
        $rows = $query->get(['r.id', 'r.ulid', 's.ulid as sale_ulid', 'sh.ulid as shift_ulid', 'r.method', 'r.amount_centavos', 'r.refunded_at']);
        $lines = DB::table('pos_refund_lines as rl')->join('pos_sale_lines as l', 'l.id', '=', 'rl.sale_line_id')
            ->whereIn('rl.refund_id', $rows->pluck('id')->all() ?: [0])->orderBy('l.line_no')
            ->get(['rl.refund_id', 'l.line_no', 'rl.qty', 'rl.amount_centavos'])->groupBy('refund_id');

        return array_values($rows->map(fn ($r) => [
            'id' => (string) $r->ulid, 'sale_id' => (string) $r->sale_ulid, 'shift_id' => (string) $r->shift_ulid, 'method' => (string) $r->method,
            'amount_centavos' => (int) ($r->amount_centavos ?? 0), 'refunded_at' => SalesTime::iso((string) $r->refunded_at),
            'lines' => array_values(($lines[$r->id] ?? collect())->map(fn ($l) => ['line_no' => (int) $l->line_no, 'qty' => (int) $l->qty, 'amount_centavos' => (int) $l->amount_centavos])->all()),
        ])->all());
    }

    /** The range, terminal scope, profile and cashier filters on a query over `pos_sales as s`; $time is the column the range applies to. */
    private function saleScope(Builder $builder, SalesQuery $query, string $time): Builder
    {
        $builder->where($time, '>=', self::utc($query->fromUtc))->where($time, '<', self::utc($query->toUtc));
        if ($query->terminalUlids !== null) {
            $builder->whereIn('s.terminal_ulid', $query->terminalUlids);
        }
        if ($query->profileUlid !== null) {
            $builder->where('s.profile_ulid', $query->profileUlid);
        }
        if ($query->cashierUserUlid !== null) {
            $builder->where('s.cashier_user_ulid', $query->cashierUserUlid);
        }

        return $builder;
    }

    /** @param array<string, string> $allowed API field => column */
    private function sorted(Builder $builder, SalesQuery $query, array $allowed, string $default, string $tieBreak = 's.id'): void
    {
        $sorted = false;
        foreach ($query->sort as ['field' => $field, 'dir' => $dir]) {
            if (isset($allowed[$field])) {
                $builder->orderBy($allowed[$field], $dir === 'asc' ? 'asc' : 'desc');
                $sorted = true;
            }
        }
        if (! $sorted) {
            $builder->orderBy($default, 'desc');
        }
        $builder->orderBy($tieBreak, 'desc');
    }

    private function paged(Builder $builder, SalesQuery $query): Builder
    {
        $size = max(1, min(self::MAX_PAGE_SIZE, $query->pageSize));

        return $builder->forPage(max(1, $query->pageNumber), $size);
    }

    private static function reference(?string $encrypted, bool $reveal): ?string
    {
        if ($encrypted === null) {
            return null;
        }
        $plain = Crypt::decryptString($encrypted);

        return $reveal ? $plain : '•••-•••-'.mb_substr($plain, -3);
    }

    private static function prefix(string $value): string
    {
        return addcslashes($value, '\\%_').'%';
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
