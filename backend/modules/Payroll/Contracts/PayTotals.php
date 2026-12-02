<?php

declare(strict_types=1);

namespace Modules\Payroll\Contracts;

/** Sums over released entries: year-to-date for one employee, or remittance totals for a pay-date range. */
final readonly class PayTotals
{
    public function __construct(
        public int $entries,
        public int $grossCentavos,
        public int $sssCentavos,
        public int $philhealthCentavos,
        public int $pagibigCentavos,
        public int $taxCentavos,
        public int $loansCentavos,
        public int $otherDeductionsCentavos,
        public int $netCentavos,
    ) {}
}
