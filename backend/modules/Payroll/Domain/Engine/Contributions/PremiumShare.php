<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine\Contributions;

use Modules\Payroll\Domain\Engine\Basis;
use Modules\Payroll\Domain\Engine\Contribution;
use Modules\Shared\Domain\Math;

/**
 * PhilHealth `premium_share`: premium = R(clamp(B, floor, ceiling) × rate, 1e6); the employee pays
 * R(premium × share, 1e6). (Fixes legacy defect 10: the employer's half is never charged to the employee.)
 */
final readonly class PremiumShare implements Contribution
{
    public function __construct(
        private Basis $basis,
        private int $ratePpm,
        private int $salaryFloorCentavos,
        private int $salaryCeilingCentavos,
        private int $employeeSharePpm,
    ) {}

    public function basis(): Basis
    {
        return $this->basis;
    }

    public function amount(int $basisCentavos): int
    {
        $salary = max($this->salaryFloorCentavos, min($basisCentavos, $this->salaryCeilingCentavos));
        $premium = Math::mulDivRoundHalfUp($salary, $this->ratePpm, 1_000_000);

        return Math::mulDivRoundHalfUp($premium, $this->employeeSharePpm, 1_000_000);
    }
}
