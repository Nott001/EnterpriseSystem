<?php

declare(strict_types=1);

namespace Modules\Reporting\Privacy;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\InventoryEntry;
use Modules\Shared\Application\Privacy\PersonalDataProvider;
use Modules\Shared\Application\Privacy\PersonalDataSet;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Application\Privacy\SubjectRows;

/** Rebuildable reporting projections that copy one person's facts. */
final readonly class ReportingPersonalData implements PersonalDataProvider
{
    public function module(): string
    {
        return 'reporting';
    }

    public function collect(SubjectRef $subject): PersonalDataSet
    {
        $payroll = $subject->employeeUlid === null ? collect() : DB::table('rpt_payroll_entries')
            ->where('employee_ulid', $subject->employeeUlid)->orderBy('pay_date')->get();
        $reviews = $subject->userUlid === null ? collect() : DB::table('rpt_access_review_items')
            ->where('user_ulid', $subject->userUlid)->orderBy('id')->get(['user_ulid', 'snapshot', 'decision', 'comment', 'decided_at']);

        $payrollRows = $payroll->map(static fn (object $r): array => (array) $r)->all();
        $reviewRows = $reviews->map(static function (object $r): array {
            $row = (array) $r;
            $row['snapshot'] = is_string($row['snapshot'] ?? null)
                ? (json_decode($row['snapshot'], true, 16, JSON_THROW_ON_ERROR) ?: [])
                : $row['snapshot'];

            return $row;
        })->all();

        return new PersonalDataSet(
            json: ['payroll_entries' => $payrollRows, 'access_review_items' => $reviewRows],
            datasets: ['rpt_payroll_entries' => SubjectRows::from($payroll), 'rpt_access_review_items' => SubjectRows::from($reviews)],
        );
    }

    public function inventory(): array
    {
        $entries = [];
        foreach (['employee_no' => 'pi', 'employee_name' => 'pi', 'department_name' => 'internal', 'position_title' => 'internal'] as $field => $class) {
            $entries[] = new InventoryEntry('rpt_payroll_entries', $field, $class, 'Payroll reporting', 'Employment contract; legal obligation', 'reporting.payroll', ['reports.payroll']);
        }
        foreach (['basic_hours_x100', 'honorarium_hours_x100', 'other_hours_x100', 'gross_centavos', 'sss_centavos', 'philhealth_centavos', 'pagibig_centavos', 'taxable_centavos', 'tax_centavos', 'loans_centavos', 'other_deductions_centavos', 'total_deductions_centavos', 'net_centavos'] as $field) {
            $entries[] = new InventoryEntry('rpt_payroll_entries', $field, 'confidential', 'Payroll reporting', 'Employment contract; legal obligation', 'reporting.payroll', ['reports.payroll']);
        }
        foreach (['user_ulid' => 'internal', 'snapshot' => 'confidential', 'decision' => 'internal', 'comment' => 'internal'] as $field => $class) {
            $entries[] = new InventoryEntry('rpt_access_review_items', $field, $class, 'Periodic access review evidence', 'Legal obligation', 'reporting.access_reviews', ['audit.read']);
        }

        return $entries;
    }
}
