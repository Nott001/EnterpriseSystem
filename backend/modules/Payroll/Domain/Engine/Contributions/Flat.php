<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine\Contributions;

use Modules\Payroll\Domain\Engine\Basis;
use Modules\Payroll\Domain\Engine\Contribution;

/** Pag-IBIG `flat`: the same amount every contribution period. */
final readonly class Flat implements Contribution
{
    public function __construct(
        private int $amountCentavos,
        private Basis $basis = Basis::Gross,
    ) {}

    public function basis(): Basis
    {
        return $this->basis;
    }

    public function amount(int $basisCentavos): int
    {
        return $this->amountCentavos;
    }
}
