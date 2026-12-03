<?php

declare(strict_types=1);

namespace Modules\Reporting\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reporting\Application\Reports\EmployeeReports;
use Modules\Reporting\Application\Reports\ReportQuery;
use Modules\Shared\Domain\Clock;

/** GET /reports/employees/* (spec 11 §3.1, §6; reports.employees). */
final class EmployeeReportsController
{
    use Responds;

    public function __construct(private readonly EmployeeReports $reports, private readonly Clock $clock) {}

    public function list(Request $request): JsonResponse
    {
        /** @var array<array-key, mixed> $raw */
        $raw = $request->query();
        $query = ReportQuery::from($raw, EmployeeReports::LIST_SORT, EmployeeReports::LIST_FILTERS, $this->clock, ranged: false);

        return self::report($this->reports->list($query), $query);
    }

    public function headcount(Request $request): JsonResponse
    {
        /** @var array<array-key, mixed> $raw */
        $raw = $request->query();
        $query = ReportQuery::from($raw, [], ['department'], $this->clock);
        $result = $this->reports->headcount($query);

        return self::report($result, $query, ['series' => $result['series']]);
    }
}
