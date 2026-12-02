<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine\Contributions;

use Modules\Payroll\Domain\Engine\Basis;
use Modules\Payroll\Domain\Engine\Contribution;
use Modules\Shared\Domain\Math;

/**
 * SSS `msc_step`: the monthly salary credit rounds the basis to the nearest step between the minimum and the
 * maximum (spec 10 §2.2), then EE = R(MSC × rate, 1e6).
 */
final readonly class MscStep implements Contribution
{
    public function __construct(
        private Basis $basis,
        private int $mscMinCentavos,
        private int $mscMaxCentavos,
        private int $stepCentavos,
        private int $employeeRatePpm,
    ) {}

    public function basis(): Basis
    {
        return $this->basis;
    }

    public function amount(int $basisCentavos): int
    {
        return Math::mulDivRoundHalfUp($this->salaryCredit($basisCentavos), $this->employeeRatePpm, 1_000_000);
    }

    public function salaryCredit(int $basisCentavos): int
    {
        $half = intdiv($this->stepCentavos, 2);
        if ($basisCentavos < $this->mscMinCentavos + $half) {
            return $this->mscMinCentavos;
        }
        if ($basisCentavos >= $this->mscMaxCentavos - $half) {
            return $this->mscMaxCentavos;
        }

        $steps = intdiv($basisCentavos - ($this->mscMinCentavos + $half), $this->stepCentavos) + 1;

        return $this->mscMinCentavos + $steps * $this->stepCentavos;
    }
}
