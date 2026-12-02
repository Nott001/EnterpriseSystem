<?php

declare(strict_types=1);

use Modules\Payroll\Domain\Loans\LoanSchedule;
use Modules\Payroll\Domain\Loans\LoanStatus;
use Modules\Payroll\Domain\Loans\LoanType;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

it('deducts the amortization or what is left, and savings their deposit', function (): void {
    expect(LoanSchedule::defaultDeduction(LoanType::SalaryLoan, 150_000, 100_000))->toBe(100_000)
        ->and(LoanSchedule::defaultDeduction(LoanType::SalaryLoan, 50_000, 100_000))->toBe(50_000)
        ->and(LoanSchedule::defaultDeduction(LoanType::SavingsDeposit, 0, 25_000))->toBe(25_000);
});

it('refuses a loan deduction above the balance or below zero', function (int $amount): void {
    LoanSchedule::checkDeduction(LoanType::SssLoan, 50_000, $amount);
})->with([50_001, -1])->throws(DomainRuleViolation::class);

it('allows any non-negative savings deposit and a loan deduction down to zero', function (): void {
    LoanSchedule::checkDeduction(LoanType::SavingsDeposit, 0, 99_000);
    LoanSchedule::checkDeduction(LoanType::SssLoan, 50_000, 0);
    LoanSchedule::checkDeduction(LoanType::SssLoan, 50_000, 50_000);
})->throwsNoExceptions();

it('closes a loan when it reaches zero and keeps a savings deposit active', function (): void {
    expect(LoanSchedule::post(LoanType::SalaryLoan, 50_000, LoanStatus::Active, 50_000))
        ->toBe(['balance_centavos' => 0, 'status' => LoanStatus::Closed])
        ->and(LoanSchedule::post(LoanType::SalaryLoan, 150_000, LoanStatus::Active, 100_000))
        ->toBe(['balance_centavos' => 50_000, 'status' => LoanStatus::Active])
        ->and(LoanSchedule::post(LoanType::SavingsDeposit, 100_000, LoanStatus::Active, 50_000))
        ->toBe(['balance_centavos' => 150_000, 'status' => LoanStatus::Active]);
});

it('names each type for pay lines', function (): void {
    expect(LoanType::PagibigLoan->code())->toBe('PAGIBIG_LOAN')
        ->and(LoanType::PagibigLoan->label())->toBe('Pag-IBIG loan')
        ->and(LoanType::SavingsDeposit->isSavings())->toBeTrue();
});
