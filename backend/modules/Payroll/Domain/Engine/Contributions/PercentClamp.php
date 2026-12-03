<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine\Contributions;

use Modules\Payroll\Domain\Engine\Basis;
use Modules\Payroll\Domain\Engine\Contribution;
use Modules\Shared\Domain\Math;

/** PhilHealth `percent_clamp`: clamp(R(B × rate, 1e6), min, max). */
final readonly class PercentClamp implements Contribution
{
    public function __construct(
        private Basis $basis,
        private int $ratePpm,
        private int $minCentavos,
        private int $maxCentavos,
    ) {}

    public function basis(): Basis
    {
        return $this->basis;
    }

    public function amount(int $basisCentavos): int
    {
        $amount = Math::mulDivRoundHalfUp($basisCentavos, $this->ratePpm, 1_000_000);

        return max($this->minCentavos, min($amount, $this->maxCentavos));
    }
}
