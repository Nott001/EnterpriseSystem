<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

use Modules\Shared\Domain\Math;

/**
 * Annual withholding tax table (spec 10 §2.2). The validator guarantees ascending, contiguous brackets with
 * chained bases, so tax never decreases as income rises (legacy defect 1).
 */
final readonly class TaxTable
{
    /** @param list<TaxBracket> $brackets */
    public function __construct(
        public TaxableBasis $taxableBasis,
        public array $brackets,
    ) {}

    public function annualTax(int $annualCentavos): int
    {
        foreach ($this->brackets as $bracket) {
            if ($annualCentavos > $bracket->overCentavos
                && ($bracket->upToCentavos === null || $annualCentavos <= $bracket->upToCentavos)) {
                return $bracket->baseCentavos
                    + Math::mulDivRoundHalfUp($annualCentavos - $bracket->overCentavos, $bracket->ratePpm, 1_000_000);
            }
        }

        return 0; // annual ≤ 0
    }

    /** Tax for one pay period: the taxable amount annualised, taxed, and split back (R(tax_annual, periods)). */
    public function periodTax(int $taxablePeriodCentavos, int $periodsPerYear): int
    {
        if ($taxablePeriodCentavos <= 0) {
            return 0;
        }

        $annual = Math::checked($taxablePeriodCentavos * $periodsPerYear);

        return Math::divRoundHalfUp($this->annualTax($annual), $periodsPerYear);
    }
}
