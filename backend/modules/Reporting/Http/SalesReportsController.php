<?php

declare(strict_types=1);

namespace Modules\Reporting\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reporting\Application\Reports\ReportQuery;
use Modules\Reporting\Application\Reports\SalesReports;
use Modules\Reporting\Application\Reports\SalesScope;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Domain\Clock;

/** GET /reports/sales/{report} (spec 11 §3.3, §6; reports.sales, terminal scope per ADR 035 item 10). */
final class SalesReportsController
{
    use Responds;

    private const VIEWS = ['discounts' => ['types', 'lines'], 'payments' => ['methods', 'references']];

    public function __construct(private readonly SalesReports $reports, private readonly SalesScope $scope, private readonly Clock $clock) {}

    public function __invoke(Request $request, string $report): JsonResponse
    {
        [$sortable, $filters] = SalesReports::REPORTS[$report];
        /** @var array<array-key, mixed> $raw */
        $raw = $request->query();
        $query = ReportQuery::from($raw, $sortable, $filters, $this->clock, defaultPreset: $report === 'transactions' ? 'today' : 'this_month');
        $view = $query->filters['view'] ?? null;
        if ($view !== null && ! in_array($view, self::VIEWS[$report] ?? [], true)) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'filter[view] must be one of '.implode(', ', self::VIEWS[$report] ?? []).'.', ['parameter' => 'filter[view]']);
        }

        // References stay masked on screen, whatever the caller holds (ADR 035 item 11).
        return self::report($this->reports->run($report, $query, $this->scope->terminals()), $query);
    }
}
