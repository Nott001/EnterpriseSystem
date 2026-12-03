<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Sales\Contracts\SalesPage;
use Modules\Sales\Contracts\SalesQuery;
use Modules\Sales\Contracts\SalesReader;
use Modules\Shared\Domain\Math;

/**
 * Sales reports (spec 11 §3.3, ADR 035 items 3, 9, 10 and 11). Aggregates read the rpt_sales_* projections;
 * row lists read SalesReader. Every query is limited to the caller's terminal scope (SalesScope).
 *
 * @phpstan-type Result array{rows: list<array<string, mixed>>, total: int, totals: array<string, int>}
 */
final readonly class SalesReports
{
    /** Report name => [sortable fields, filters]. */
    public const REPORTS = [
        'transactions' => [['completed_at', 'receipt_no', 'amount_due_centavos'], ['terminal', 'profile', 'cashier', 'product', 'discount', 'status', 'receipt_no']],
        'daily' => [['date', 'sale_count', 'net_centavos'], ['terminal', 'profile', 'cashier']],
        'by-product' => [['name', 'qty', 'net_centavos'], ['terminal', 'profile']],
        'by-page' => [['page_name', 'qty', 'net_centavos'], ['terminal', 'profile']],
        'by-profile' => [['profile_name', 'sale_count', 'net_centavos'], ['terminal', 'cashier']],
        'by-cashier' => [['cashier_name', 'sale_count', 'net_centavos'], ['terminal', 'profile']],
        'by-terminal' => [['terminal_code', 'sale_count', 'net_centavos'], ['terminal', 'profile', 'cashier']],
        'discounts' => [['discount_code', 'line_count', 'discount_centavos', 'completed_at'], ['terminal', 'discount', 'view']],
        'payments' => [['method', 'payment_count', 'amount_centavos', 'completed_at'], ['terminal', 'method', 'view']],
        'voids-refunds' => [[], ['terminal', 'cashier']],
        'readings' => [[], ['terminal']],
        'heatmap' => [[], ['terminal']],
    ];

    private const DAILY_SUMS = ['sale_count', 'qty', 'gross_centavos', 'discount_centavos', 'net_centavos', 'vatable_centavos', 'vat_centavos',
        'vat_exempt_centavos', 'void_count', 'void_centavos', 'refund_count', 'refund_centavos'];

    public function __construct(private SalesReader $sales, private UserDirectory $users) {}

    /**
     * @param  ?list<string>  $scope  The caller's terminals (null for every terminal), from SalesScope.
     * @param  bool  $revealReferences  Senior and PWD references in full: exports only (ADR 035 item 11).
     * @return Result
     */
    public function run(string $report, ReportQuery $q, ?array $scope, bool $revealReferences = false): array
    {
        $terminals = SalesScope::within($scope, $q->filters['terminal'] ?? null);

        return match ($report) {
            'transactions' => self::page($this->sales->transactions($this->salesQuery($q, $terminals))),
            'daily' => $this->daily($q, $terminals),
            'by-product' => $this->byProduct($q, $terminals, ['product_ulid'], 'name'),
            'by-page' => $this->byProduct($q, $terminals, ['page_name'], 'page_name'),
            'by-profile' => $this->byDaily($q, $terminals, 'profile_ulid', 'profile_name'),
            'by-cashier' => $this->byDaily($q, $terminals, 'cashier_user_ulid', 'cashier_name'),
            'by-terminal' => $this->byDaily($q, $terminals, 'terminal_ulid', 'terminal_code'),
            'discounts' => $this->discounts($q, $terminals, $revealReferences),
            'payments' => $this->payments($q, $terminals),
            'voids-refunds' => $this->voidsAndRefunds($q, $terminals),
            'readings' => self::page($this->sales->readings($this->salesQuery($q, $terminals))),
            'heatmap' => $this->heatmap($q, $terminals),
            default => throw new \InvalidArgumentException("Unknown sales report {$report}."),
        };
    }

    /**
     * @param  ?list<string>  $terminals
     * @return Result
     */
    private function daily(ReportQuery $q, ?array $terminals): array
    {
        $rows = $this->dailyBase($q, $terminals)->groupBy('date')->selectRaw('date, '.self::sumsOf(self::DAILY_SUMS))->get()
            ->map(fn ($r) => ['date' => (string) $r->date] + self::withDerived(self::ints($r, self::DAILY_SUMS)))->all();

        return $this->aggregate(array_values($rows), $q, self::DAILY_SUMS, 'date');
    }

    /**
     * By profile, cashier or terminal, from rpt_sales_daily.
     *
     * @param  ?list<string>  $terminals
     * @param  'profile_ulid'|'cashier_user_ulid'|'terminal_ulid'  $key
     * @param  'profile_name'|'cashier_name'|'terminal_code'  $label
     * @return Result
     */
    private function byDaily(ReportQuery $q, ?array $terminals, string $key, string $label): array
    {
        $rows = $this->dailyBase($q, $terminals)->groupBy($key)->selectRaw("{$key} AS id, MAX({$label}) AS label, ".self::sumsOf(self::DAILY_SUMS))->get()
            ->map(fn ($r) => ['id' => (string) $r->id, $label => (string) $r->label] + self::withDerived(self::ints($r, self::DAILY_SUMS)))->all();

        return $this->withShares($this->aggregate(array_values($rows), $q, self::DAILY_SUMS, $label));
    }

    /**
     * @param  ?list<string>  $terminals
     * @param  list<string>  $group
     * @return Result
     */
    private function byProduct(ReportQuery $q, ?array $terminals, array $group, string $label): array
    {
        $sums = ['qty', 'gross_centavos', 'discount_centavos', 'net_centavos', 'refund_qty', 'refund_centavos'];
        $base = $this->ranged(DB::table('rpt_sales_product_daily'), $q, $terminals);
        if (isset($q->filters['profile'])) {
            $base->where('profile_ulid', $q->filters['profile']);
        }
        $select = $label === 'name' ? 'product_ulid AS id, MAX(sku) AS sku, MAX(name) AS name, MAX(page_name) AS page_name, ' : 'page_name, ';
        $rows = $base->groupBy($group)->selectRaw($select.self::sumsOf($sums))->get()->map(function ($r) use ($label, $sums): array {
            $head = $label === 'name'
                ? ['id' => (string) $r->id, 'sku' => (string) $r->sku, 'name' => (string) $r->name, 'page_name' => $r->page_name === null ? null : (string) $r->page_name]
                : ['page_name' => $r->page_name === null ? null : (string) $r->page_name];

            return $head + self::ints($r, $sums);
        })->all();

        return $this->withShares($this->aggregate(array_values($rows), $q, $sums, $label));
    }

    /**
     * By discount code from the projection, or with filter[view]=lines the discounted lines (references masked).
     *
     * @param  ?list<string>  $terminals
     * @return Result
     */
    private function discounts(ReportQuery $q, ?array $terminals, bool $revealReferences): array
    {
        if (($q->filters['view'] ?? null) === 'lines') {
            return self::page($this->sales->discountLines($this->salesQuery($q, $terminals), $revealReferences));
        }
        $sums = ['line_count', 'discount_centavos', 'vat_exempt_centavos'];
        $base = $this->ranged(DB::table('rpt_sales_discount_daily'), $q, $terminals);
        if (isset($q->filters['discount'])) {
            $base->where('discount_code', $q->filters['discount']);
        }
        $rows = $base->groupBy('discount_code')->selectRaw('discount_code, '.self::sumsOf($sums))->get()
            ->map(fn ($r) => ['discount_code' => (string) $r->discount_code] + self::ints($r, $sums))->all();

        return $this->aggregate(array_values($rows), $q, $sums, 'discount_code');
    }

    /**
     * By method (net of change) from the projection, or with filter[view]=references each payment with its reference.
     *
     * @param  ?list<string>  $terminals
     * @return Result
     */
    private function payments(ReportQuery $q, ?array $terminals): array
    {
        if (($q->filters['view'] ?? null) === 'references') {
            return self::page($this->sales->paymentReferences($this->salesQuery($q, $terminals)));
        }
        $sums = ['payment_count', 'amount_centavos'];
        $base = $this->ranged(DB::table('rpt_sales_payment_daily'), $q, $terminals);
        if (isset($q->filters['method'])) {
            $base->where('method', $q->filters['method']);
        }
        $rows = $base->groupBy('method')->selectRaw('method, '.self::sumsOf($sums))->get()
            ->map(fn ($r) => ['method' => (string) $r->method] + self::ints($r, $sums))->all();

        return $this->aggregate(array_values($rows), $q, $sums, 'method');
    }

    /**
     * @param  ?list<string>  $terminals
     * @return Result
     */
    private function voidsAndRefunds(ReportQuery $q, ?array $terminals): array
    {
        $page = $this->sales->voidsAndRefunds($this->salesQuery($q, $terminals));
        $ids = array_values(array_unique(array_filter(array_map(fn (array $r) => $r['authorized_by'] ?? null, $page->rows), 'is_string')));
        $names = $ids === [] ? [] : $this->users->displayNames($ids);
        $rows = array_map(fn (array $r) => $r + ['authorized_by_name' => is_string($r['authorized_by'] ?? null) ? ($names[$r['authorized_by']] ?? null) : null], $page->rows);

        return ['rows' => $rows, 'total' => $page->total, 'totals' => $page->totals];
    }

    /**
     * One row per weekday (1 = Monday) in Manila time, with the day's totals and the sale count in each hour
     * (h00 … h23). Hours with no sales are zero.
     *
     * @param  ?list<string>  $terminals
     * @return Result
     */
    private function heatmap(ReportQuery $q, ?array $terminals): array
    {
        [$from, $to] = $q->utcBounds();
        $rows = [];
        for ($weekday = 1; $weekday <= 7; $weekday++) {
            $rows[$weekday] = ['weekday' => $weekday, 'sale_count' => 0, 'net_centavos' => 0];
            for ($hour = 0; $hour < 24; $hour++) {
                $rows[$weekday][sprintf('h%02d', $hour)] = 0;
            }
        }
        foreach ($terminals === [] ? [] : $this->sales->hourly($from, $to, $terminals, (string) config('reporting.timezone')) as $c) {
            $rows[$c['weekday']]['sale_count'] += $c['sale_count'];
            $rows[$c['weekday']]['net_centavos'] += $c['net_centavos'];
            $rows[$c['weekday']][sprintf('h%02d', $c['hour'])] += $c['sale_count'];
        }
        $rows = array_values($rows);

        return ['rows' => array_values(array_slice($rows, ($q->pageNumber - 1) * $q->pageSize, $q->pageSize)), 'total' => count($rows), 'totals' => [
            'sale_count' => array_sum(array_column($rows, 'sale_count')), 'net_centavos' => array_sum(array_column($rows, 'net_centavos')),
        ]];
    }

    /**
     * @param  ?list<string>  $terminals
     */
    private function dailyBase(ReportQuery $q, ?array $terminals): Builder
    {
        $base = $this->ranged(DB::table('rpt_sales_daily'), $q, $terminals);
        foreach (['profile' => 'profile_ulid', 'cashier' => 'cashier_user_ulid'] as $filter => $column) {
            if (isset($q->filters[$filter])) {
                $base->where($column, $q->filters[$filter]);
            }
        }

        return $base;
    }

    /**
     * @param  ?list<string>  $terminals
     */
    private function ranged(Builder $table, ReportQuery $q, ?array $terminals): Builder
    {
        $range = $q->range ?? throw new \LogicException('Sales reports need a range.');
        $table->whereBetween('date', [$range->from, $range->to]);
        if ($terminals !== null) {
            $terminals === [] ? $table->whereRaw('1 = 0') : $table->whereIn('terminal_ulid', $terminals);
        }

        return $table;
    }

    /**
     * @param  ?list<string>  $terminals
     */
    private function salesQuery(ReportQuery $q, ?array $terminals): SalesQuery
    {
        [$from, $to] = $q->utcBounds();
        $f = $q->filters;

        return new SalesQuery($from, $to, $terminals, $f['profile'] ?? null, $f['cashier'] ?? null, $f['product'] ?? null, $f['discount'] ?? null,
            $f['status'] ?? null, $f['receipt_no'] ?? null, $f['method'] ?? null, $q->sort, $q->pageNumber, $q->pageSize);
    }

    /**
     * Totals over every non-empty row, then the requested sort and page.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $sums
     * @return Result
     */
    private function aggregate(array $rows, ReportQuery $q, array $sums, string $defaultSort): array
    {
        // A void zeroes its sale's counters but keeps the row; such rows say nothing.
        $rows = array_values(array_filter($rows, fn (array $r) => array_filter(array_intersect_key($r, array_flip($sums))) !== []));
        $totals = [];
        foreach ($sums as $column) {
            $totals[$column] = array_sum(array_column($rows, $column));
        }
        if (in_array('net_centavos', $sums, true) && in_array('refund_centavos', $sums, true)) {
            $totals = self::withDerived($totals);
        }
        $sort = $q->sort === [] ? [['field' => $defaultSort, 'dir' => 'asc']] : $q->sort;
        usort($rows, function (array $a, array $b) use ($sort): int {
            foreach ($sort as ['field' => $field, 'dir' => $dir]) {
                $c = ($a[$field] ?? null) <=> ($b[$field] ?? null);
                if ($c !== 0) {
                    return $dir === 'asc' ? $c : -$c;
                }
            }

            return 0;
        });

        return ['rows' => array_values(array_slice($rows, ($q->pageNumber - 1) * $q->pageSize, $q->pageSize)), 'total' => count($rows), 'totals' => $totals];
    }

    /**
     * share_ppm of net on each row of the page (spec 11 §3.3 "share %"), against the whole filtered net.
     *
     * @param  Result  $result
     * @return Result
     */
    private function withShares(array $result): array
    {
        $net = $result['totals']['net_centavos'] ?? 0;
        $result['rows'] = array_map(fn (array $r) => $r + ['share_ppm' => $net > 0 ? Math::divRoundHalfUp((int) $r['net_centavos'] * 1_000_000, $net) : 0], $result['rows']);

        return $result;
    }

    /**
     * Net after refunds and the average ticket (ADR 035 item 3).
     *
     * @param  array<string, int>  $sums
     * @return array<string, int>
     */
    private static function withDerived(array $sums): array
    {
        $sums['net_after_refunds_centavos'] = ($sums['net_centavos'] ?? 0) - ($sums['refund_centavos'] ?? 0);
        if (array_key_exists('sale_count', $sums)) {
            $sums['average_ticket_centavos'] = $sums['sale_count'] > 0 ? Math::divRoundHalfUp($sums['net_centavos'] ?? 0, $sums['sale_count']) : 0;
        }

        return $sums;
    }

    /**
     * @param  list<string>  $columns  Column names from this class's constants, never from input.
     * @return literal-string
     */
    private static function sumsOf(array $columns): string
    {
        /** @var literal-string $sql */
        $sql = implode(', ', array_map(fn (string $c) => "COALESCE(SUM({$c}), 0) AS {$c}", $columns));

        return $sql;
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, int>
     */
    private static function ints(object $row, array $columns): array
    {
        $out = [];
        foreach ($columns as $c) {
            $out[$c] = (int) ($row->{$c} ?? 0);
        }

        return $out;
    }

    /**
     * @return Result
     */
    private static function page(SalesPage $page): array
    {
        return ['rows' => $page->rows, 'total' => $page->total, 'totals' => $page->totals];
    }
}
