<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

/** One line of a pay breakdown, stored as a `pay_entry_lines` row. */
final readonly class PayLine
{
    public function __construct(
        public LineKind $kind,
        public string $code,
        public string $label,
        public int $amountCentavos,
        public ?int $quantityX100 = null,
        public ?int $rateCentavos = null,
        public ?string $loanUlid = null,
        public ?string $referenceEntryUlid = null,
        public ?string $note = null,
    ) {}
}
