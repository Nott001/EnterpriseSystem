<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Reports;

use Illuminate\Support\Facades\DB;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Identity\Contracts\UserAccounts;

/** Employee reports (spec 11 §3.1; reports.employees). */
final readonly class EmployeeReports
{
    public const LIST_SORT = ['employee_no', 'surname', 'date_hired'];

    public const LIST_FILTERS = ['q', 'status', 'employment_status', 'department', 'position', 'city', 'province'];

    public function __construct(private EmployeeDirectory $employees, private UserAccounts $accounts) {}

    /**
     * The Employee List: the directory as a report, with whether each employee has a linked account.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, totals: array<string, int>}
     */
    public function list(ReportQuery $q): array
    {
        $page = $this->employees->report($q->filters, $q->sort, $q->pageNumber, $q->pageSize);
        $linked = $this->accounts->linkedAccounts(array_map(fn (array $r) => $r['id'], $page['rows']));
        $rows = array_map(fn (array $r) => $r + ['account_linked' => isset($linked[$r['id']])], $page['rows']);

        return ['rows' => $rows, 'total' => $page['total'], 'totals' => ['count' => $page['total']]];
    }

    /**
     * Headcount by department for the range: headcount on the first and last day, hires and separations in the
     * range; `series` is the total headcount per day for the chart.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, totals: array<string, int>, series: list<array{date: string, headcount: int}>}
     */
    public function headcount(ReportQuery $q): array
    {
        $range = $q->range ?? throw new \LogicException('Headcount needs a range.');
        $base = DB::table('rpt_headcount_daily')->whereBetween('date', [$range->from, $range->to]);
        if (isset($q->filters['department'])) {
            $base->where('department_ulid', $q->filters['department']);
        }
        $byDepartment = (clone $base)->groupBy('department_ulid')->selectRaw('department_ulid,
            SUM(CASE WHEN date = ? THEN headcount ELSE 0 END) AS headcount_start,
            SUM(CASE WHEN date = ? THEN headcount ELSE 0 END) AS headcount_end,
            SUM(hires) AS hires, SUM(separations) AS separations', [$range->from, $range->to])->get();
        $names = $this->employees->departmentNames();
        $rows = $byDepartment->map(fn ($r) => [
            'department_id' => (string) $r->department_ulid, 'department' => $names[$r->department_ulid] ?? '—',
            'headcount_start' => (int) $r->headcount_start, 'headcount_end' => (int) $r->headcount_end, 'hires' => (int) $r->hires, 'separations' => (int) $r->separations,
        ])->sortBy('department')->values();
        $totals = ['headcount_start' => (int) $rows->sum('headcount_start'), 'headcount_end' => (int) $rows->sum('headcount_end'),
            'hires' => (int) $rows->sum('hires'), 'separations' => (int) $rows->sum('separations')];
        $series = (clone $base)->groupBy('date')->orderBy('date')->selectRaw('date, SUM(headcount) AS headcount')->get()
            ->map(fn ($r) => ['date' => (string) $r->date, 'headcount' => (int) $r->headcount])->values()->all();
        /** @var list<array{date: string, headcount: int}> $series */

        return [
            'rows' => array_values($rows->forPage($q->pageNumber, $q->pageSize)->all()),
            'total' => $rows->count(), 'totals' => $totals, 'series' => $series,
        ];
    }
}
