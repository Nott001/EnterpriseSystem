<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Widgets;

use Illuminate\Support\Facades\DB;
use Modules\Reporting\Application\Reports\ReportQuery;
use Modules\Reporting\Application\Reports\SalesScope;
use Modules\Reporting\Contracts\DashboardWidget;
use Modules\Shared\Domain\Clock;

/** The five best-selling products by net over the last 7 days, today included (spec 11 §5; terminal scope). */
final readonly class TopProductsWidget implements DashboardWidget
{
    public function __construct(private SalesScope $scope, private Clock $clock) {}

    public function key(): string
    {
        return 'top_products';
    }

    public function permission(): string
    {
        return 'reports.sales';
    }

    public function data(string $userUlid): array
    {
        $today = ReportQuery::today($this->clock);
        $from = (new \DateTimeImmutable($today))->modify('-6 days')->format('Y-m-d');
        $items = WidgetQueries::scoped(DB::table('rpt_sales_product_daily')->whereBetween('date', [$from, $today]), $this->scope->terminals())
            ->groupBy('product_ulid')->selectRaw('product_ulid, MAX(name) AS name, SUM(qty) AS qty, SUM(net_centavos) AS net')
            ->havingRaw('SUM(net_centavos) > 0')->orderByDesc('net')->orderBy('name')->limit(5)->get()
            ->map(fn ($r) => ['product_id' => (string) $r->product_ulid, 'name' => (string) $r->name, 'qty' => (int) $r->qty, 'net_centavos' => (int) $r->net])->all();

        return ['from' => $from, 'to' => $today, 'items' => array_values($items)];
    }
}
