<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Projections;

use Illuminate\Support\Facades\DB;
use Modules\Payroll\Contracts\PayrollReader;

/** One rpt_payroll_entries row per released entry, with the run's snapshots and hours (spec 11 §2, ADR 035 item 9). */
final readonly class PayrollProjection
{
    public const RELEASED = 'payroll.released';

    public function __construct(private PayrollReader $payroll, private ProcessedEvents $processed) {}

    public function released(string $runUlid): void
    {
        $run = $this->payroll->run($runUlid) ?? throw new \RuntimeException("Pay run {$runUlid} not found.");
        if ($run->status !== 'released') {
            throw new \RuntimeException("Pay run {$runUlid} is not released.");
        }
        foreach ($this->payroll->entries($runUlid) as $e) {
            $this->processed->once($e->ulid, self::RELEASED, function () use ($run, $e): void {
                DB::table('rpt_payroll_entries')->insert([
                    'entry_ulid' => $e->ulid, 'run_ulid' => $run->ulid, 'period_code' => $run->periodCode, 'pay_date' => $run->payDate,
                    'employee_ulid' => $e->employeeUlid, 'employee_no' => $e->employeeNo, 'employee_name' => $e->employeeName,
                    'department_name' => $e->departmentName, 'position_title' => $e->positionTitle,
                    'basic_hours_x100' => $e->basicHoursX100, 'honorarium_hours_x100' => $e->honorariumHoursX100, 'other_hours_x100' => $e->otherHoursX100,
                    'gross_centavos' => $e->grossCentavos, 'sss_centavos' => $e->sssCentavos, 'philhealth_centavos' => $e->philhealthCentavos,
                    'pagibig_centavos' => $e->pagibigCentavos, 'taxable_centavos' => $e->taxableCentavos, 'tax_centavos' => $e->taxCentavos,
                    'loans_centavos' => $e->loansCentavos, 'other_deductions_centavos' => $e->otherDeductionsCentavos,
                    'total_deductions_centavos' => $e->totalDeductionsCentavos, 'net_centavos' => $e->netCentavos,
                ]);
            });
        }
    }
}
