<?php

declare(strict_types=1);

namespace Modules\Reporting\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reporting\Application\Reports\PayrollReports;
use Modules\Reporting\Application\Reports\ReportQuery;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Domain\Clock;

/** GET /reports/payroll/* (spec 11 §3.2, §6; reports.payroll). */
final class PayrollReportsController
{
    use Responds;

    public function __construct(private readonly PayrollReports $reports, private readonly Clock $clock) {}

    public function register(Request $request): JsonResponse
    {
        $query = $this->query($request, PayrollReports::REGISTER_SORT, PayrollReports::REGISTER_FILTERS);

        return self::report($this->reports->register(self::required($request, 'run_id'), $query), $query);
    }

    public function runs(Request $request): JsonResponse
    {
        $query = $this->query($request, [], []);
        $year = PayrollReports::year(self::optional($request, 'year'), (int) substr(ReportQuery::today($this->clock), 0, 4));

        return self::report($this->reports->runs($year, $query), $query, ['year' => $year]);
    }

    public function history(Request $request): JsonResponse
    {
        $query = $this->query($request, [], []);
        $year = PayrollReports::year(self::optional($request, 'year'), (int) substr(ReportQuery::today($this->clock), 0, 4));

        return self::report($this->reports->history(self::required($request, 'employee_id'), $year, $query), $query, ['year' => $year]);
    }

    public function remittances(Request $request): JsonResponse
    {
        $query = $this->query($request, ['employee_no', 'employee_name'], []);
        $month = PayrollReports::month(self::optional($request, 'month') ?? substr(ReportQuery::today($this->clock), 0, 7));

        return self::report($this->reports->remittances($month, $query), $query, ['month' => $month]);
    }

    public function ytd(Request $request): JsonResponse
    {
        $query = $this->query($request, PayrollReports::YTD_SORT, []);
        $year = PayrollReports::year(self::optional($request, 'year'), (int) substr(ReportQuery::today($this->clock), 0, 4));

        return self::report($this->reports->yearToDate($year, $query), $query, ['year' => $year]);
    }

    /**
     * @param  list<string>  $sortable
     * @param  list<string>  $filters
     */
    private function query(Request $request, array $sortable, array $filters): ReportQuery
    {
        /** @var array<array-key, mixed> $raw */
        $raw = $request->query();

        return ReportQuery::from($raw, $sortable, $filters, $this->clock, ranged: false);
    }

    private static function optional(Request $request, string $name): ?string
    {
        $value = $request->query($name);
        if ($value !== null && ! is_string($value)) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', "{$name} must be a single value.", ['parameter' => $name]);
        }

        return $value;
    }

    private static function required(Request $request, string $name): string
    {
        $value = self::optional($request, $name);
        if ($value === null || preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $value) !== 1) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', "{$name} is required and must be a ULID.", ['parameter' => $name]);
        }

        return $value;
    }
}
