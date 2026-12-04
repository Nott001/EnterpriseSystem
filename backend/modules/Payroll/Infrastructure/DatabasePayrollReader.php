<?php

declare(strict_types=1);

namespace Modules\Payroll\Infrastructure;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Payroll\Contracts\PayEntrySummary;
use Modules\Payroll\Contracts\PayLineView;
use Modules\Payroll\Contracts\PayrollReader;
use Modules\Payroll\Contracts\PayRunSummary;
use Modules\Payroll\Contracts\PayslipSummary;
use Modules\Payroll\Contracts\PayTotals;
use Modules\Payroll\Domain\Runs\SegregationOfDuties;

final class DatabasePayrollReader implements PayrollReader
{
    public function run(string $runUlid): ?PayRunSummary
    {
        $row = self::runs()->where('r.ulid', $runUlid)->first();

        return $row === null ? null : self::runOf($row);
    }

    public function releasedRuns(string $fromPayDate, string $toPayDate): array
    {
        return array_values(self::runs()->where('r.status', 'released')->whereBetween('p.pay_date', [$fromPayDate, $toPayDate])
            ->orderBy('p.pay_date')->orderBy('r.id')->get()->map(fn ($r) => self::runOf($r))->all());
    }

    public function runsInStatus(string $status): array
    {
        return array_values(self::runs()->where('r.status', $status)->orderBy('p.pay_date')->orderBy('r.id')->get()->map(fn ($r) => self::runOf($r))->all());
    }

    public function runsAwaitingDecisionBy(string $userUlid): array
    {
        $rows = self::runs()->where('r.status', 'submitted')->orderBy('p.pay_date')->orderBy('r.id')->get();
        /** @var array<int, list<string>> $editors run id => users who edited an entry */
        $editors = [];
        foreach (DB::table('pay_entries')->whereIn('run_id', $rows->pluck('id'))->get(['run_id', 'edited_by']) as $e) {
            $list = is_string($e->edited_by) ? json_decode($e->edited_by, true) : null;
            $editors[(int) $e->run_id] = [...$editors[(int) $e->run_id] ?? [], ...(is_array($list) ? array_values(array_filter($list, is_string(...))) : [])];
        }

        return array_values($rows
            ->filter(fn ($r) => SegregationOfDuties::allows($userUlid, (string) $r->created_by, $r->submitted_by === null ? null : (string) $r->submitted_by, $editors[(int) $r->id] ?? []))
            ->map(fn ($r) => self::runOf($r))->all());
    }

    public function runForDate(string $payrollGroup, string $date): ?PayRunSummary
    {
        $row = self::runs()->where('p.payroll_group', $payrollGroup)->where('p.start_date', '<=', $date)->where('p.end_date', '>=', $date)
            ->orderByDesc('p.start_date')->first();

        return $row === null ? null : self::runOf($row);
    }

    public function entries(string $runUlid): array
    {
        return array_values(DB::table('pay_entries as e')->join('pay_runs as r', 'r.id', '=', 'e.run_id')->where('r.ulid', $runUlid)
            ->orderBy('e.employee_no')->get(['e.*', 'r.ulid as run_ulid'])
            ->map(fn ($e) => new PayEntrySummary(
                $e->ulid, $e->run_ulid, $e->employee_ulid, $e->employee_no, $e->employee_name, $e->department_name, $e->position_title,
                (int) $e->gross_centavos, (int) $e->sss_centavos, (int) $e->philhealth_centavos, (int) $e->pagibig_centavos,
                (int) $e->taxable_centavos, (int) $e->tax_centavos, (int) $e->loans_centavos, (int) $e->other_deductions_centavos,
                (int) $e->total_deductions_centavos, (int) $e->net_centavos, $e->status,
                (int) $e->basic_hours_x100, (int) $e->honorarium_hours_x100, (int) $e->other_hours_x100,
            ))->all());
    }

    public function lines(string $entryUlid): array
    {
        return array_values(DB::table('pay_entry_lines as l')->join('pay_entries as e', 'e.id', '=', 'l.entry_id')->where('e.ulid', $entryUlid)
            ->orderBy('l.sort')->orderBy('l.id')->get(['l.*'])
            ->map(fn ($l) => new PayLineView(
                $l->kind, $l->code, $l->label, $l->quantity_x100 === null ? null : (int) $l->quantity_x100,
                $l->rate_centavos === null ? null : (int) $l->rate_centavos, (int) $l->amount_centavos, $l->note,
            ))->all());
    }

    public function payslipsOf(string $employeeUlid): array
    {
        return array_values(self::released()->join('pay_payslips as s', 's.entry_id', '=', 'e.id')->where('e.employee_ulid', $employeeUlid)
            ->orderByDesc('p.pay_date')->orderByDesc('s.id')
            ->get(['s.ulid', 's.payslip_no', 'e.ulid as entry_ulid', 'e.employee_ulid', 'p.code', 'p.pay_date', 'e.gross_centavos', 'e.net_centavos', 's.published_at'])
            ->map(fn ($s) => new PayslipSummary(
                $s->ulid, $s->payslip_no, $s->entry_ulid, $s->employee_ulid, $s->code, $s->pay_date,
                (int) $s->gross_centavos, (int) $s->net_centavos, (string) $s->published_at,
            ))->all());
    }

    public function yearToDate(string $employeeUlid, string $upToPayDate): PayTotals
    {
        return self::totals(self::released()->where('e.employee_ulid', $employeeUlid)
            ->whereBetween('p.pay_date', [substr($upToPayDate, 0, 4).'-01-01', $upToPayDate]));
    }

    public function remittance(string $fromPayDate, string $toPayDate): PayTotals
    {
        return self::totals(self::released()->whereBetween('p.pay_date', [$fromPayDate, $toPayDate]));
    }

    private static function runs(): Builder
    {
        return DB::table('pay_runs as r')->join('pay_periods as p', 'p.id', '=', 'r.period_id')->join('pay_rule_sets as s', 's.id', '=', 'r.rule_set_id')
            ->select(['r.*', 'p.code as period_code', 'p.start_date', 'p.end_date', 'p.pay_date', 's.code as rule_set_code', 's.version as rule_set_version']);
    }

    private static function runOf(\stdClass $r): PayRunSummary
    {
        return new PayRunSummary(
            $r->ulid, $r->period_code, $r->payroll_group, $r->start_date, $r->end_date, $r->pay_date, $r->status, $r->rule_set_code,
            (int) $r->rule_set_version, (int) $r->headcount, (int) $r->gross_centavos, (int) $r->deductions_centavos, (int) $r->net_centavos,
            $r->released_at === null ? null : (string) $r->released_at,
        );
    }

    private static function released(): Builder
    {
        return DB::table('pay_entries as e')->join('pay_runs as r', 'r.id', '=', 'e.run_id')->join('pay_periods as p', 'p.id', '=', 'r.period_id')
            ->where('r.status', 'released');
    }

    private static function totals(Builder $query): PayTotals
    {
        $t = $query->selectRaw('COUNT(*) AS n, COALESCE(SUM(e.gross_centavos),0) AS gross, COALESCE(SUM(e.sss_centavos),0) AS sss,
            COALESCE(SUM(e.philhealth_centavos),0) AS ph, COALESCE(SUM(e.pagibig_centavos),0) AS pi, COALESCE(SUM(e.tax_centavos),0) AS tax,
            COALESCE(SUM(e.loans_centavos),0) AS loans, COALESCE(SUM(e.other_deductions_centavos),0) AS other, COALESCE(SUM(e.net_centavos),0) AS net')->first();

        return new PayTotals(
            (int) ($t->n ?? 0), (int) ($t->gross ?? 0), (int) ($t->sss ?? 0), (int) ($t->ph ?? 0), (int) ($t->pi ?? 0),
            (int) ($t->tax ?? 0), (int) ($t->loans ?? 0), (int) ($t->other ?? 0), (int) ($t->net ?? 0),
        );
    }
}
