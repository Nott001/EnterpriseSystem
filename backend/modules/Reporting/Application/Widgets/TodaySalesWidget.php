<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Widgets;

use Illuminate\Support\Facades\DB;
use Modules\Reporting\Application\Reports\ReportQuery;
use Modules\Reporting\Application\Reports\SalesScope;
use Modules\Reporting\Contracts\DashboardWidget;
use Modules\Sales\Contracts\SalesReader;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Math;

/** Today's sales against the same weekday last week, and open shifts (spec 11 §5; terminal scope, ADR 035 item 19). */
final readonly class TodaySalesWidget implements DashboardWidget
{
    public function __construct(private SalesScope $scope, private SalesReader $sales, private Clock $clock) {}

    public function key(): string
    {
        return 'today_sales';
    }

    public function permission(): string
    {
        return 'reports.sales';
    }

    public function data(string $userUlid): array
    {
        $terminals = $this->scope->terminals();
        $today = ReportQuery::today($this->clock);
        $lastWeek = (new \DateTimeImmutable($today))->modify('-7 days')->format('Y-m-d');
        $day = fn (string $date) => WidgetQueries::scoped(DB::table('rpt_sales_daily')->where('date', $date), $terminals)
            ->selectRaw('COALESCE(SUM(sale_count), 0) AS n, COALESCE(SUM(net_centavos), 0) AS net')->first();
        $now = $day($today);
        $before = $day($lastWeek);
        $count = (int) ($now->n ?? 0);
        $net = (int) ($now->net ?? 0);

        return [
            'date' => $today, 'net_centavos' => $net, 'sale_count' => $count,
            'avg_ticket_centavos' => $count > 0 ? Math::divRoundHalfUp($net, $count) : 0,
            'last_week_net_centavos' => (int) ($before->net ?? 0),
            'open_shifts' => $terminals === [] ? 0 : count($this->sales->openShifts($terminals)),
        ];
    }
}
