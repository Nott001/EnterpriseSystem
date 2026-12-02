<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Loans;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Math;

/**
 * Loan and savings arithmetic (spec 10 §2.4, ADR 034 items 7 and 9). A loan deducts min(amortization, balance)
 * and closes at 0; a savings deposit deducts its amount and its balance grows. Balances change only on release.
 */
final class LoanSchedule
{
    /** The default deduction for one period. */
    public static function defaultDeduction(LoanType $type, int $balanceCentavos, int $amortizationCentavos): int
    {
        return $type->isSavings() ? $amortizationCentavos : min($amortizationCentavos, $balanceCentavos);
    }

    /** A deduction someone entered for this period: 0 up to the balance for a loan (LOAN_AMOUNT_EXCEEDS_BALANCE). */
    public static function checkDeduction(LoanType $type, int $balanceCentavos, int $amountCentavos): void
    {
        if ($amountCentavos < 0) {
            throw new DomainRuleViolation('LOAN_AMOUNT_EXCEEDS_BALANCE', 'A loan or savings deduction cannot be negative.');
        }
        if (! $type->isSavings() && $amountCentavos > $balanceCentavos) {
            throw new DomainRuleViolation('LOAN_AMOUNT_EXCEEDS_BALANCE', 'This deduction is more than the loan\'s remaining balance.');
        }
    }

    /**
     * The balance after posting a released deduction, and whether the loan closes.
     *
     * @return array{balance_centavos: int, status: LoanStatus}
     */
    public static function post(LoanType $type, int $balanceCentavos, LoanStatus $status, int $amountCentavos): array
    {
        if ($type->isSavings()) {
            return ['balance_centavos' => Math::checked($balanceCentavos + $amountCentavos), 'status' => $status];
        }

        $balance = max(0, $balanceCentavos - $amountCentavos);

        return ['balance_centavos' => $balance, 'status' => $balance === 0 ? LoanStatus::Closed : $status];
    }
}
