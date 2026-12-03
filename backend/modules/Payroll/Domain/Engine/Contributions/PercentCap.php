<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine\Contributions;

use Modules\Payroll\Domain\Engine\Basis;
use Modules\Payroll\Domain\Engine\Contribution;
use Modules\Shared\Domain\Math;

/** SSS `percent_cap`: min(R(B × rate, 1e6), cap); 0 below the optional `zero_below` threshold. */
final readonly class PercentCap implements Contribution
{
    public function __construct(
        private Basis $basis,
        private int $ratePpm,
        private int $capCentavos,
        private ?int $zeroBelowCentavos = null,
    ) {}

    public function basis(): Basis
    {
        return $this->basis;
    }

    public function amount(int $basisCentavos): int
    {
        if ($this->zeroBelowCentavos !== null && $basisCentavos < $this->zeroBelowCentavos) {
            return 0;
        }

        return min(Math::mulDivRoundHalfUp($basisCentavos, $this->ratePpm, 1_000_000), $this->capCentavos);
    }
}
