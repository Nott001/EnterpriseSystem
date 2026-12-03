<?php

declare(strict_types=1);

namespace Modules\Payroll\Privacy;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\InventoryEntry;
use Modules\Shared\Application\Privacy\PersonalDataProvider;
use Modules\Shared\Application\Privacy\PersonalDataSet;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Application\Privacy\SubjectRows;

/** Pay entries, payslips, loans and ledger rows belonging to one employee. */
final readonly class PayrollPersonalData implements PersonalDataProvider
{
    private const ENTRY_COLUMNS = [
        'id', 'ulid', 'run_id', 'employee_no', 'employee_name', 'department_name', 'position_title',
        'basic_rate_centavos', 'basic_hours_x100', 'honorarium_rate_centavos', 'honorarium_hours_x100',
        'other_rate_centavos', 'other_hours_x100', 'gross_centavos', 'sss_centavos', 'philhealth_centavos',
        'pagibig_centavos', 'taxable_centavos', 'tax_centavos', 'loans_centavos', 'other_deductions_centavos',
        'total_deductions_centavos', 'net_centavos', 'status', 'created_at',
    ];

    public function module(): string
    {
        return 'payroll';
    }

    public function collect(SubjectRef $subject): PersonalDataSet
    {
        if ($subject->employeeUlid === null) {
            return new PersonalDataSet;
        }

        $entries = DB::table('pay_entries')->where('employee_ulid', $subject->employeeUlid)
            ->orderBy('created_at')->orderBy('id')->get(self::ENTRY_COLUMNS);
        $entryIds = $entries->pluck('id')->all();
        $entryUlids = $entries->pluck('ulid')->filter()->all();
        $loans = DB::table('pay_loans')->where('employee_ulid', $subject->employeeUlid)->orderBy('id')
            ->get(['ulid', 'type', 'principal_centavos', 'amortization_centavos', 'balance_centavos', 'start_period_id', 'status', 'created_at']);
        $installments = $entryIds === [] ? collect() : DB::table('pay_entry_lines')->whereIn('entry_id', $entryIds)
            ->orderBy('entry_id')->orderBy('sort')
            ->get(['entry_id', 'kind', 'code', 'label', 'quantity_x100', 'rate_centavos', 'amount_centavos', 'loan_id', 'reference_entry_ulid', 'note', 'sort']);
        $payslips = DB::table('pay_payslips')->where('employee_ulid', $subject->employeeUlid)->orderBy('published_at')
            ->get(['ulid', 'payslip_no', 'published_at']);
        $ledger = DB::table('pay_loan_ledger as l')->join('pay_loans as loan', 'loan.id', '=', 'l.loan_id')
            ->join('pay_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('loan.employee_ulid', $subject->employeeUlid)
            ->orderBy('l.id')->get(['l.amount_centavos', 'l.balance_after_centavos', 'l.posted_at', 'e.ulid as entry_ulid']);

        $entryRows = $entries->map(static fn (object $r): array => (array) $r)->all();
        $lineRows = $installments->map(static fn (object $r): array => (array) $r)->all();
        $loanRows = $loans->map(static fn (object $r): array => (array) $r)->all();
        $payslipRows = $payslips->map(static fn (object $r): array => (array) $r)->all();
        $ledgerRows = $ledger->map(static fn (object $r): array => (array) $r)->all();

        return new PersonalDataSet(
            json: [
                'pay_entries' => $entryRows,
                'pay_entry_lines' => $lineRows,
                'pay_loans' => $loanRows,
                'pay_loan_ledger' => $ledgerRows,
                'pay_payslips' => $payslipRows,
            ],
            datasets: [
                'pay_entries' => SubjectRows::from($entries),
                'pay_entry_lines' => SubjectRows::from($installments),
                'pay_loans' => SubjectRows::from($loans),
                'pay_loan_ledger' => SubjectRows::from($ledger),
                'pay_payslips' => SubjectRows::from($payslips),
            ],
        );
    }

    public function inventory(): array
    {
        $entry = [
            'employee_no' => ['pi', 'Identifying the employee on pay records'],
            'employee_name' => ['pi', 'Identifying the employee on pay records'],
            'department_name' => ['internal', 'Organisation reporting'],
            'position_title' => ['internal', 'Organisation reporting'],
            'basic_hours_x100' => ['confidential', 'Computing pay'],
            'honorarium_hours_x100' => ['confidential', 'Computing pay'],
            'other_hours_x100' => ['confidential', 'Computing pay'],
            'basic_rate_centavos' => ['confidential', 'Computing pay'],
            'honorarium_rate_centavos' => ['confidential', 'Computing pay'],
            'other_rate_centavos' => ['confidential', 'Computing pay'],
            'gross_centavos' => ['confidential', 'Recording pay'],
            'sss_centavos' => ['confidential', 'Recording statutory contributions'],
            'philhealth_centavos' => ['confidential', 'Recording statutory contributions'],
            'pagibig_centavos' => ['confidential', 'Recording statutory contributions'],
            'taxable_centavos' => ['confidential', 'Recording taxable income'],
            'tax_centavos' => ['confidential', 'Recording withholding tax'],
            'loans_centavos' => ['confidential', 'Recording loan deductions'],
            'other_deductions_centavos' => ['confidential', 'Recording deductions'],
            'total_deductions_centavos' => ['confidential', 'Recording deductions'],
            'net_centavos' => ['confidential', 'Paying the employee'],
        ];
        $entries = [];
        foreach ($entry as $field => [$class, $purpose]) {
            $entries[] = new InventoryEntry('pay_entries', $field, $class, $purpose, 'Employment contract; legal obligation', 'payroll.records', ['payroll.prepare', 'payroll.approve']);
        }
        foreach (['kind', 'code', 'label', 'quantity_x100', 'rate_centavos', 'amount_centavos', 'note'] as $field) {
            $entries[] = new InventoryEntry('pay_entry_lines', $field, 'confidential', 'Payslip breakdown', 'Employment contract; legal obligation', 'payroll.records', ['payroll.prepare', 'payroll.approve', 'self.payslips']);
        }
        $entries[] = new InventoryEntry('pay_payslips', 'payslip_no', 'confidential', 'Publishing the payslip', 'Employment contract; legal obligation', 'payroll.records', ['self.payslips', 'reports.payroll']);
        $entries[] = new InventoryEntry('pay_payslips', 'employee_ulid', 'confidential', 'Linking the payslip to its employee', 'Employment contract; legal obligation', 'payroll.records', ['self.payslips', 'reports.payroll']);
        foreach (['type', 'principal_centavos', 'amortization_centavos', 'balance_centavos', 'status'] as $field) {
            $entries[] = new InventoryEntry('pay_loans', $field, 'confidential', 'Deducting loans and growing savings', 'Employment contract', 'payroll.loans', ['payroll.prepare']);
        }
        foreach (['amount_centavos', 'balance_after_centavos', 'posted_at'] as $field) {
            $entries[] = new InventoryEntry('pay_loan_ledger', $field, 'confidential', 'Recording loan and savings postings', 'Employment contract', 'payroll.loans', ['payroll.prepare']);
        }

        return $entries;
    }
}
