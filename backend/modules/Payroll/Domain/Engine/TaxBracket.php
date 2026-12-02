<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

/** One annual bracket: over < annual ≤ up_to (open-ended when up_to is null). Centavos and ppm. */
final readonly class TaxBracket
{
    public function __construct(
        public int $overCentavos,
        public ?int $upToCentavos,
        public int $baseCentavos,
        public int $ratePpm,
    ) {}
}
