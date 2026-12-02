<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine\Contributions;

/** One row of a contribution table: from ≤ basis ≤ to (open-ended when `to` is null). */
final readonly class BracketRow
{
    public function __construct(
        public int $fromCentavos,
        public ?int $toCentavos,
        public int $employeeCentavos,
    ) {}
}
