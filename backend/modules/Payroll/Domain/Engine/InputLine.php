<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

/**
 * A user-entered line on a pay entry (ADR 034 item 4): a loan or savings deduction, an itemized other
 * deduction, or a signed earning adjustment. Amounts are centavos; only adjustments may be negative.
 */
final readonly class InputLine
{
    public function __construct(
        public string $code,
        public string $label,
        public int $amountCentavos,
        public ?string $loanUlid = null,
        public ?string $referenceEntryUlid = null,
        public ?string $note = null,
    ) {}
}
