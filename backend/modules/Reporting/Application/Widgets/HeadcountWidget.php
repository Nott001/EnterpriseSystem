<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Widgets;

use Illuminate\Support\Facades\DB;
use Modules\Reporting\Application\Reports\ReportQuery;
use Modules\Reporting\Contracts\DashboardWidget;
use Modules\Shared\Domain\Clock;

/** Active headcount on the latest projected day, and this month's hires and separations (spec 11 §5). */
final readonly class HeadcountWidget implements DashboardWidget
{
    public function __construct(private Clock $clock) {}

    public function key(): string
    {
        return 'headcount';
    }

    public function permission(): string
    {
        return 'reports.employees';
    }

    public function data(string $userUlid): array
    {
        $today = ReportQuery::today($this->clock);
        $latest = DB::table('rpt_headcount_daily')->where('date', '<=', $today)->max('date');
        $month = DB::table('rpt_headcount_daily')->whereBetween('date', [substr($today, 0, 8).'01', $today])
            ->selectRaw('COALESCE(SUM(hires), 0) AS hires, COALESCE(SUM(separations), 0) AS separations')->first();

        return [
            'as_of' => $latest === null ? null : (string) $latest,
            'active' => $latest === null ? 0 : (int) DB::table('rpt_headcount_daily')->where('date', $latest)->sum('headcount'),
            'hires' => (int) ($month->hires ?? 0),
            'separations' => (int) ($month->separations ?? 0),
        ];
    }
}
