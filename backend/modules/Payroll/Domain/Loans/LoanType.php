<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Loans;

enum LoanType: string
{
    case SssLoan = 'sss_loan';
    case PagibigLoan = 'pagibig_loan';
    case SalaryLoan = 'salary_loan';
    case FacultySavingsLoan = 'faculty_savings_loan';
    case OtherLoan = 'other_loan';
    case SavingsDeposit = 'savings_deposit';

    /** Savings deposits grow their balance; everything else is a loan paid down (ADR 034 item 7). */
    public function isSavings(): bool
    {
        return $this === self::SavingsDeposit;
    }

    public function code(): string
    {
        return strtoupper($this->value);
    }

    public function label(): string
    {
        return match ($this) {
            self::SssLoan => 'SSS loan',
            self::PagibigLoan => 'Pag-IBIG loan',
            self::SalaryLoan => 'Salary loan',
            self::FacultySavingsLoan => 'Faculty savings loan',
            self::OtherLoan => 'Other loan',
            self::SavingsDeposit => 'Savings deposit',
        };
    }
}
