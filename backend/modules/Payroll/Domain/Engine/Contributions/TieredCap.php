<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine\Contributions;

use Modules\Payroll\Domain\Engine\Basis;
use Modules\Payroll\Domain\Engine\Contribution;
use Modules\Shared\Domain\Math;

/** Pag-IBIG `tiered_cap`: rate = B ≤ low_threshold ? low_rate : rate; min(R(B × rate, 1e6), cap). */
final readonly class TieredCap implements Contribution
{
    public function __construct(
        private Basis $basis,
        private int $lowThresholdCentavos,
        private int $lowRatePpm,
        private int $ratePpm,
        private int $capCentavos,
    ) {}

    public function basis(): Basis
    {
        return $this->basis;
    }

    public function amount(int $basisCentavos): int
    {
        $rate = $basisCentavos <= $this->lowThresholdCentavos ? $this->lowRatePpm : $this->ratePpm;

        return min(Math::mulDivRoundHalfUp($basisCentavos, $rate, 1_000_000), $this->capCentavos);
    }
}
