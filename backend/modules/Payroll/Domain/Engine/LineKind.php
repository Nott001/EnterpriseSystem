<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

enum LineKind: string
{
    case Earning = 'earning';
    case Contribution = 'contribution';
    case Tax = 'tax';
    case Loan = 'loan';
    case Savings = 'savings';
    case Other = 'other';
    case Adjustment = 'adjustment';

    /** Lines the engine writes; the others are entered by people and kept by compute (ADR 034 item 4). */
    public function isComputed(): bool
    {
        return in_array($this, [self::Earning, self::Contribution, self::Tax], true);
    }
}
