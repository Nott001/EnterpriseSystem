<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

/** Everything one pay entry needs for one period. Money in centavos, hours × 100 (00 §4). */
final readonly class PayInputs
{
    /**
     * @param  list<InputLine>  $adjustments  signed earning adjustments
     * @param  list<InputLine>  $loans  loan deductions for this period
     * @param  list<InputLine>  $savings  savings deposits for this period
     * @param  list<InputLine>  $otherDeductions  itemized other deductions (OTHER_1…OTHER_4)
     */
    public function __construct(
        public int $basicRateCentavos = 0,
        public int $basicHoursX100 = 0,
        public int $honorariumRateCentavos = 0,
        public int $honorariumHoursX100 = 0,
        public int $otherRateCentavos = 0,
        public int $otherHoursX100 = 0,
        public array $adjustments = [],
        public array $loans = [],
        public array $savings = [],
        public array $otherDeductions = [],
    ) {}
}
