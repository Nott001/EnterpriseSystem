<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine\Contributions;

use Modules\Payroll\Domain\Engine\Basis;
use Modules\Payroll\Domain\Engine\Contribution;

/** SSS `bracket_table`: look up the row whose range holds the basis (legacy 2019 table, Appendix A). */
final readonly class BracketTable implements Contribution
{
    /** @param list<BracketRow> $rows ascending and contiguous from 0, the last one open-ended (validated) */
    public function __construct(
        private Basis $basis,
        private array $rows,
    ) {}

    public function basis(): Basis
    {
        return $this->basis;
    }

    public function amount(int $basisCentavos): int
    {
        foreach ($this->rows as $row) {
            if ($basisCentavos >= $row->fromCentavos && ($row->toCentavos === null || $basisCentavos <= $row->toCentavos)) {
                return $row->employeeCentavos;
            }
        }

        return 0; // below the first row (a negative basis never reaches here: gross < 0 is NET_NEGATIVE)
    }
}
