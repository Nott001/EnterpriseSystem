<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Payroll\Contracts\PayrollReader;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\Exceptions\NotFound;

/**
 * Payroll reports (spec 11 §3.2; reports.payroll), all read from rpt_payroll_entries (ADR 035 item 9). Government
 * IDs are always masked here (item 11); they appear in full only in an export.
 *
 * @phpstan-type Result array{rows: list<array<string, mixed>>, total: int, totals: array<string, int>}
 */
final readonly class PayrollReports
{
    public const REGISTER_SORT = ['employee_no', 'employee_name', 'department_name', 'net_centavos'];

    public const REGISTER_FILTERS = ['employee', 'department', 'position'];

    public const YTD_SORT = ['employee_no', 'employee_name', 'gross_centavos'];

    private const MONEY = ['gross_centavos', 'sss_centavos', 'philhealth_centavos', 'pagibig_centavos', 'taxable_centavos', 'tax_centavos',
        'loans_centavos', 'other_deductions_centavos', 'total_deductions_centavos', 'net_centavos'];

    private const HOURS = ['basic_hours_x100', 'honorarium_hours_x100', 'other_hours_x100'];

    public function __construct(private PayrollReader $payroll, private EmployeeDirectory $employees) {}

    /**
     * One row per employee of a released run, filterable by employee ULID, department name and position title.
     *
     * @return Result
     */
    public function register(string $runUlid, ReportQuery $q): array
    {
        $run = $this->payroll->run($runUlid);
        if ($run === null || $run->status !== 'released') {
            throw new NotFound('PAY_RUN_NOT_FOUND', 'No released pay run has this ID.');
        }
        $base = DB::table('rpt_payroll_entries')->where('run_ulid', $runUlid);
        foreach (['employee' => 'employee_ulid', 'department' => 'department_name', 'position' => 'position_title'] as $filter => $column) {
            if (isset($q->filters[$filter])) {
                $base->where($column, $q->filters[$filter]);
            }
        }
        $columns = ['entry_ulid', 'employee_ulid', 'employee_no', 'employee_name', 'department_name', 'position_title', ...self::HOURS, ...self::MONEY];
        $rows = self::sorted(clone $base, $q, 'employee_no')->forPage($q->pageNumber, $q->pageSize)->get($columns)->map(fn ($r) => [
            'entry_id' => (string) $r->entry_ulid, 'employee_id' => (string) $r->employee_ulid, 'employee_no' => (string) $r->employee_no,
            'employee_name' => (string) $r->employee_name, 'department_name' => (string) $r->department_name, 'position_title' => (string) $r->position_title,
        ] + self::ints($r, [...self::HOURS, ...self::MONEY]))->all();
        $totals = self::totals($base, [...self::HOURS, ...self::MONEY]);

        return ['rows' => array_values($rows), 'total' => $totals['entries'], 'totals' => $totals];
    }

    /**
     * The released runs with a pay date in the year, newest first, with their totals; the report pages choose a
     * register from it (an Auditor holds reports.payroll but can't list pay runs).
     *
     * @return Result
     */
    public function runs(int $year, ReportQuery $q): array
    {
        $base = DB::table('rpt_payroll_entries')->whereBetween('pay_date', ["{$year}-01-01", "{$year}-12-31"]);
        $sums = ['gross_centavos', 'total_deductions_centavos', 'net_centavos'];
        $rows = (clone $base)->groupBy('run_ulid')
            ->selectRaw('run_ulid, MAX(period_code) AS period_code, MAX(pay_date) AS pay_date, COUNT(*) AS entries, '.self::sumsOf($sums))
            ->orderByDesc('pay_date')->orderByDesc('run_ulid')->forPage($q->pageNumber, $q->pageSize)->get()->map(fn ($r) => [
                'run_id' => (string) $r->run_ulid, 'period_code' => (string) $r->period_code, 'pay_date' => (string) $r->pay_date,
                'entries' => (int) $r->entries,
            ] + self::ints($r, $sums))->all();

        return ['rows' => array_values($rows), 'total' => (int) (clone $base)->distinct()->count('run_ulid'), 'totals' => self::totals($base, $sums)];
    }

    /**
     * An employee's released pay entries in a year, newest first; the totals are the year to date.
     *
     * @return Result
     */
    public function history(string $employeeUlid, int $year, ReportQuery $q): array
    {
        $base = DB::table('rpt_payroll_entries')->where('employee_ulid', $employeeUlid)->whereBetween('pay_date', ["{$year}-01-01", "{$year}-12-31"]);
        $rows = (clone $base)->orderByDesc('pay_date')->orderByDesc('entry_ulid')->forPage($q->pageNumber, $q->pageSize)
            ->get(['entry_ulid', 'run_ulid', 'period_code', 'pay_date', 'employee_no', 'employee_name', ...self::MONEY])->map(fn ($r) => [
                'entry_id' => (string) $r->entry_ulid, 'run_id' => (string) $r->run_ulid, 'period_code' => (string) $r->period_code,
                'pay_date' => (string) $r->pay_date, 'employee_no' => (string) $r->employee_no, 'employee_name' => (string) $r->employee_name,
            ] + self::ints($r, self::MONEY))->all();
        $totals = self::totals($base, self::MONEY);

        return ['rows' => array_values($rows), 'total' => $totals['entries'], 'totals' => $totals];
    }

    /**
     * Employee shares and tax per employee for the pay dates in a month, with masked government IDs (and, for an
     * authorised export, the plain ones).
     *
     * @return Result
     */
    public function remittances(string $month, ReportQuery $q, bool $revealIds = false): array
    {
        $from = "{$month}-01";
        $to = (new \DateTimeImmutable($from))->format('Y-m-t');
        $sums = ['gross_centavos', 'sss_centavos', 'philhealth_centavos', 'pagibig_centavos', 'tax_centavos', 'net_centavos'];

        return $this->perEmployee($from, $to, $sums, $q, withIds: true, revealIds: $revealIds);
    }

    /**
     * Per employee for a year: gross, non-taxable contributions (SSS + PhilHealth + Pag-IBIG), taxable and tax withheld (BIR 2316 prep).
     *
     * @return Result
     */
    public function yearToDate(int $year, ReportQuery $q): array
    {
        $result = $this->perEmployee("{$year}-01-01", "{$year}-12-31", ['gross_centavos', 'sss_centavos', 'philhealth_centavos', 'pagibig_centavos', 'taxable_centavos', 'tax_centavos'], $q);
        $derive = fn (array $r): array => $r + ['non_taxable_contributions_centavos' => $r['sss_centavos'] + $r['philhealth_centavos'] + $r['pagibig_centavos']];
        $result['rows'] = array_map($derive, $result['rows']);
        $result['totals'] = $derive($result['totals']);

        return $result;
    }

    public static function month(?string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m', (string) $value);
        if ($date === false || $date->format('Y-m') !== $value) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'month must be a month such as 2026-11.', ['parameter' => 'month']);
        }

        return $value;
    }

    public static function year(?string $value, int $default): int
    {
        if ($value === null) {
            return $default;
        }
        if (preg_match('/^(19|20)\d{2}$/', $value) !== 1) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'year must be a year such as 2026.', ['parameter' => 'year']);
        }

        return (int) $value;
    }

    /**
     * @param  list<string>  $sums
     * @return Result
     */
    private function perEmployee(string $from, string $to, array $sums, ReportQuery $q, bool $withIds = false, bool $revealIds = false): array
    {
        $base = DB::table('rpt_payroll_entries')->whereBetween('pay_date', [$from, $to]);
        $grouped = (clone $base)->groupBy('employee_ulid')
            ->selectRaw('employee_ulid, MAX(employee_no) AS employee_no, MAX(employee_name) AS employee_name, COUNT(*) AS entries, '.self::sumsOf($sums));
        $rows = self::sorted($grouped, $q, 'employee_no')->forPage($q->pageNumber, $q->pageSize)->get()->map(fn ($r) => [
            'employee_id' => (string) $r->employee_ulid, 'employee_no' => (string) $r->employee_no, 'employee_name' => (string) $r->employee_name,
            'entries' => (int) $r->entries,
        ] + self::ints($r, $sums))->all();
        if ($withIds && $rows !== []) {
            /** @var list<string> $employeeUlids */
            $employeeUlids = array_values(array_map(fn (array $r): string => $r['employee_id'], $rows));
            $ids = $this->employees->governmentIds($employeeUlids, false);
            $none = ['sss' => null, 'tin' => null, 'philhealth' => null, 'pagibig' => null];
            // Plain IDs are for an authorised export only, with the columns ticked (ADR 035 item 11).
            $plain = $revealIds ? $this->employees->governmentIds($employeeUlids, true) : [];
            foreach ($rows as $i => $r) {
                $ulid = $employeeUlids[$i];
                $rows[$i] = $r + ['government_ids' => $ids[$ulid] ?? $none] + ($revealIds ? ['government_ids_plain' => $plain[$ulid] ?? $none] : []);
            }
        }
        $totals = self::totals($base, $sums);

        return ['rows' => array_values($rows), 'total' => (int) (clone $base)->distinct()->count('employee_ulid'), 'totals' => $totals];
    }

    private static function sorted(Builder $builder, ReportQuery $q, string $default): Builder
    {
        foreach ($q->sort === [] ? [['field' => $default, 'dir' => 'asc']] : $q->sort as ['field' => $field, 'dir' => $dir]) {
            $builder->orderBy($field, $dir);
        }

        return $builder->orderBy('employee_no');
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, int> The sums plus `entries`, the number of pay entries.
     */
    private static function totals(Builder $base, array $columns): array
    {
        $row = (clone $base)->selectRaw('COUNT(*) AS entries, '.self::sumsOf($columns))->first();

        return ['entries' => (int) ($row->entries ?? 0)] + self::ints($row ?? new \stdClass, $columns);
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
}
