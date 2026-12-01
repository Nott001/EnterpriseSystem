<?php

declare(strict_types=1);

namespace Modules\Employees\Contracts;

/** Default pay inputs for Payroll (spec 10). Money in centavos, hours × 100 (00 §4). */
final readonly class PayDefaults
{
    public function __construct(
        public int $basicRateCentavos,
        public int $honorariumRateCentavos,
        public int $otherRateCentavos,
        public int $defaultBasicHoursX100,
        public string $payrollGroup,
    ) {}
}
