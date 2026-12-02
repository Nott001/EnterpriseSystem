<?php

declare(strict_types=1);

namespace Modules\Payroll\Contracts;

/** One line of a pay entry: kind is earning, contribution, tax, loan, savings, other or adjustment. */
final readonly class PayLineView
{
    public function __construct(
        public string $kind,
        public string $code,
        public string $label,
        public ?int $quantityX100,
        public ?int $rateCentavos,
        public int $amountCentavos,
        public ?string $note,
    ) {}
}
