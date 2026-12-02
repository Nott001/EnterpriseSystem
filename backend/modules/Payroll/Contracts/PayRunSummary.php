<?php

declare(strict_types=1);

namespace Modules\Payroll\Contracts;

/** A pay run as other modules see it (spec 10 §8). Money in centavos. */
final readonly class PayRunSummary
{
    public function __construct(
        public string $ulid,
        public string $periodCode,
        public string $payrollGroup,
        public string $startDate,
        public string $endDate,
        public string $payDate,
        public string $status,
        public string $ruleSetCode,
        public int $ruleSetVersion,
        public int $headcount,
        public int $grossCentavos,
        public int $deductionsCentavos,
        public int $netCentavos,
        public ?string $releasedAt,
    ) {}
}
