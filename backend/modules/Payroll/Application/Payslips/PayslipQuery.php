<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Payslips;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Payroll\Application\Runs\EntryLines;
use Modules\Payroll\Infrastructure\Persistence\EntryLineRecord;
use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\PayslipRecord;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Application\Exceptions\NotFound;

/**
 * Released payslips (spec 10 §4.2, §4.5). Payroll staff and payroll report readers see any payslip; anyone else
 * only their own, through their account's employee link. Someone else's payslip is 404, not 403 (AC-03, BOLA).
 */
final readonly class PayslipQuery
{
    public const STAFF_PERMISSIONS = ['payroll.prepare', 'payroll.approve', 'reports.payroll'];

    public function __construct(private CurrentUser $currentUser, private SettingsReader $settings) {}

    /** @return array<string, mixed> */
    public function show(string $ulid): array
    {
        $payslip = PayslipRecord::query()->where('ulid', $ulid)->first() ?? throw new NotFound;
        if (! $this->isStaff() && ! $this->owns($payslip->employee_ulid)) {
            throw new NotFound;
        }
        $entry = EntryRecord::query()->findOrFail($payslip->entry_id);
        $meta = DB::table('pay_runs as r')->join('pay_periods as p', 'p.id', '=', 'r.period_id')->join('pay_rule_sets as s', 's.id', '=', 'r.rule_set_id')
            ->where('r.id', $entry->run_id)
            ->first(['p.code', 'p.start_date', 'p.end_date', 'p.pay_date', 'p.payroll_group', 's.code as rule_set_code', 's.version as rule_set_version']);
        if ($meta === null) {
            throw new NotFound;
        }

        $lines = EntryLines::of($entry);
        $contributions = (int) $entry->sss_centavos + (int) $entry->philhealth_centavos + (int) $entry->pagibig_centavos;

        return [
            'id' => $payslip->ulid, 'payslip_no' => $payslip->payslip_no,
            'published_at' => (new \DateTimeImmutable($payslip->published_at, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z'),
            'company' => [
                'legal_name' => $this->settings->get('company', 'legal_name'), 'trade_name' => $this->settings->get('company', 'trade_name'),
                'address' => $this->settings->get('company', 'address'), 'tin' => $this->settings->get('company', 'tin'),
            ],
            'employee' => [
                'id' => $entry->employee_ulid, 'employee_no' => $entry->employee_no, 'name' => $entry->employee_name,
                'department' => $entry->department_name, 'position' => $entry->position_title,
            ],
            'period' => [
                'code' => $meta->code, 'start_date' => $meta->start_date, 'end_date' => $meta->end_date, 'pay_date' => $meta->pay_date,
                'payroll_group' => $meta->payroll_group,
            ],
            'rule_set' => ['code' => $meta->rule_set_code, 'version' => (int) $meta->rule_set_version],
            'lines' => array_map(fn (EntryLineRecord $l) => [
                'kind' => $l->kind, 'code' => $l->code, 'label' => $l->label, 'quantity_x100' => $l->quantity_x100,
                'rate_centavos' => $l->rate_centavos, 'amount_centavos' => (int) $l->amount_centavos, 'note' => $l->note,
            ], $lines),
            'totals' => [
                'gross_centavos' => (int) $entry->gross_centavos, 'sss_centavos' => (int) $entry->sss_centavos,
                'philhealth_centavos' => (int) $entry->philhealth_centavos, 'pagibig_centavos' => (int) $entry->pagibig_centavos,
                'contributions_centavos' => $contributions, 'tax_centavos' => (int) $entry->tax_centavos,
                'loans_centavos' => (int) $entry->loans_centavos, 'other_deductions_centavos' => (int) $entry->other_deductions_centavos,
                'total_deductions_centavos' => (int) $entry->total_deductions_centavos, 'net_centavos' => (int) $entry->net_centavos,
            ],
            'ytd' => self::yearToDate($entry->employee_ulid, (string) $meta->pay_date),
        ];
    }

    /**
     * The signed-in employee's released payslips, newest first. Null when the account has no linked employee.
     *
     * @return list<array<string, mixed>>|null
     */
    public function mine(): ?array
    {
        $employee = $this->currentUser->identity()?->employeeUlid;
        if ($employee === null) {
            return null;
        }

        return array_values(DB::table('pay_payslips as s')->join('pay_entries as e', 'e.id', '=', 's.entry_id')
            ->join('pay_runs as r', 'r.id', '=', 'e.run_id')->join('pay_periods as p', 'p.id', '=', 'r.period_id')
            ->where('s.employee_ulid', $employee)->where('r.status', 'released')
            ->orderByDesc('p.pay_date')->orderByDesc('s.id')
            ->get(['s.ulid', 's.payslip_no', 'p.code', 'p.start_date', 'p.end_date', 'p.pay_date', 'e.gross_centavos', 'e.total_deductions_centavos', 'e.net_centavos'])
            ->map(fn ($r) => [
                'id' => $r->ulid, 'payslip_no' => $r->payslip_no,
                'period' => ['code' => $r->code, 'start_date' => $r->start_date, 'end_date' => $r->end_date, 'pay_date' => $r->pay_date],
                'gross_centavos' => (int) $r->gross_centavos, 'total_deductions_centavos' => (int) $r->total_deductions_centavos,
                'net_centavos' => (int) $r->net_centavos,
            ])->all());
    }

    /**
     * Sums of released payslips in the same calendar year, up to and including this pay date.
     *
     * @return array<string, int>
     */
    private static function yearToDate(string $employeeUlid, string $payDate): array
    {
        $sums = DB::table('pay_payslips as s')->join('pay_entries as e', 'e.id', '=', 's.entry_id')
            ->join('pay_runs as r', 'r.id', '=', 'e.run_id')->join('pay_periods as p', 'p.id', '=', 'r.period_id')
            ->where('s.employee_ulid', $employeeUlid)->where('r.status', 'released')
            ->whereBetween('p.pay_date', [substr($payDate, 0, 4).'-01-01', $payDate])
            ->selectRaw('COALESCE(SUM(e.gross_centavos), 0) AS gross, COALESCE(SUM(e.tax_centavos), 0) AS tax, COALESCE(SUM(e.sss_centavos + e.philhealth_centavos + e.pagibig_centavos), 0) AS contributions')
            ->first();

        return [
            'gross_centavos' => (int) ($sums->gross ?? 0), 'tax_centavos' => (int) ($sums->tax ?? 0),
            'contributions_centavos' => (int) ($sums->contributions ?? 0),
        ];
    }

    private function isStaff(): bool
    {
        foreach (self::STAFF_PERMISSIONS as $permission) {
            if ($this->currentUser->can($permission)) {
                return true;
            }
        }

        return false;
    }

    private function owns(string $employeeUlid): bool
    {
        $mine = $this->currentUser->identity()?->employeeUlid;

        return $mine !== null && hash_equals($mine, $employeeUlid);
    }
}
