<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Widgets;

use Illuminate\Support\Facades\DB;
use Modules\Reporting\Application\Reports\ReportQuery;
use Modules\Reporting\Application\Reports\SalesScope;
use Modules\Reporting\Contracts\DashboardWidget;
use Modules\Shared\Domain\Clock;

/**
 * This month's sales for the dashboard charts (ADR 040 item 4): net per day, the month to date against the same
 * days last month, the top five products' share (plus "Other") and the split by payment method. Terminal scope
 * as the other sales widgets; read from the projections only.
 */
final readonly class SalesMonthWidget implements DashboardWidget
{
    public const TOP = 5;

    public function __construct(private SalesScope $scope, private Clock $clock) {}

    public function key(): string
    {
        return 'sales_month';
    }

    public function permission(): string
    {
        return 'reports.sales';
    }

    public function data(string $userUlid): array
    {
        $terminals = $this->scope->terminals();
        $today = new \DateTimeImmutable(ReportQuery::today($this->clock));
        $from = $today->format('Y-m-01');
        $to = $today->format('Y-m-d');
        $prevFrom = $today->modify('first day of last month');
        // The same number of days last month, clamped to its end (31 March compares with 1–28/29 February).
        $prevTo = min($prevFrom->modify('+'.((int) $today->format('j') - 1).' days'), $today->modify('last day of last month'));

        $perDay = WidgetQueries::scoped(DB::table('rpt_sales_daily')->whereBetween('date', [$from, $to]), $terminals)
            ->groupBy('date')->selectRaw('date, SUM(net_centavos) AS net, SUM(sale_count) AS n')->get()
            ->mapWithKeys(fn ($r) => [substr((string) $r->date, 0, 10) => ['net' => (int) $r->net, 'n' => (int) $r->n]])->all();
        $days = [];
        $total = 0;
        $count = 0;
        for ($d = new \DateTimeImmutable($from); $d <= $today; $d = $d->modify('+1 day')) {
            $key = $d->format('Y-m-d');
            $net = $perDay[$key]['net'] ?? 0;
            $total += $net;
            $count += $perDay[$key]['n'] ?? 0;
            $days[] = ['date' => $key, 'net_centavos' => $net];
        }
        $previous = (int) WidgetQueries::scoped(DB::table('rpt_sales_daily')
            ->whereBetween('date', [$prevFrom->format('Y-m-d'), $prevTo->format('Y-m-d')]), $terminals)->sum('net_centavos');

        $products = WidgetQueries::scoped(DB::table('rpt_sales_product_daily')->whereBetween('date', [$from, $to]), $terminals)
            ->groupBy('product_ulid')->selectRaw('product_ulid, MAX(name) AS name, SUM(qty) AS qty, SUM(net_centavos) AS net')
            ->havingRaw('SUM(net_centavos) > 0')->orderByDesc('net')->orderBy('name')->get();
        $top = $products->take(self::TOP)
            ->map(fn ($r) => ['name' => (string) $r->name, 'qty' => (int) $r->qty, 'net_centavos' => (int) $r->net])->values()->all();
        $other = (int) $products->slice(self::TOP)->sum(fn ($r) => (int) $r->net);
        if ($other > 0) {
            $top[] = ['name' => 'Other products', 'qty' => (int) $products->slice(self::TOP)->sum(fn ($r) => (int) $r->qty), 'net_centavos' => $other];
        }

        $methods = WidgetQueries::scoped(DB::table('rpt_sales_payment_daily')->whereBetween('date', [$from, $to]), $terminals)
            ->groupBy('method')->selectRaw('method, SUM(amount_centavos) AS amount, SUM(payment_count) AS n')
            ->havingRaw('SUM(amount_centavos) > 0')->orderByDesc('amount')->orderBy('method')->get()
            ->map(fn ($r) => ['method' => (string) $r->method, 'count' => (int) $r->n, 'amount_centavos' => (int) $r->amount])->values()->all();

        return [
            'from' => $from,
            'to' => $to,
            'net_centavos' => $total,
            'sale_count' => $count,
            'previous_net_centavos' => $previous,
            'days' => $days,
            'products' => $top,
            'payment_methods' => $methods,
        ];
    }
}
