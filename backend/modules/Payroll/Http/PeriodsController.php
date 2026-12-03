<?php

declare(strict_types=1);

namespace Modules\Payroll\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Payroll\Application\Periods\Periods;
use Modules\Payroll\Http\Requests\GeneratePeriodsRequest;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;

/** Pay periods (spec 10 §3, §6). */
final class PeriodsController
{
    use Responds;

    public function __construct(private readonly Periods $periods, private readonly PayrollPresenter $presenter) {}

    public function index(Request $request): JsonResponse
    {
        $filter = $request->query('filter');
        $filter = is_array($filter) ? $filter : [];
        $group = isset($filter['payroll_group']) && is_string($filter['payroll_group']) ? $filter['payroll_group'] : null;
        if ($group !== null && ! in_array($group, Periods::GROUPS, true)) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'filter[payroll_group] must be SEMI_MONTHLY or MONTHLY.', ['parameter' => 'filter[payroll_group]']);
        }
        $year = $filter['year'] ?? null;
        if ($year !== null && (! is_string($year) || preg_match('/^\d{4}$/', $year) !== 1)) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'filter[year] must be a four-digit year.', ['parameter' => 'filter[year]']);
        }

        return self::many($this->presenter->periods($this->periods->list($group, $year === null ? null : (int) $year)));
    }

    public function store(GeneratePeriodsRequest $request): JsonResponse
    {
        ['created' => $created, 'periods' => $periods] = $this->periods->generate((int) $request->validated('year'), (string) $request->validated('payroll_group'));

        return self::many($this->presenter->periods($periods), ['created' => $created])->setStatusCode($created > 0 ? 201 : 200);
    }
}
