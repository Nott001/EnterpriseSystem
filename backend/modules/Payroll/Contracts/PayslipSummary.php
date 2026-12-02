<?php

declare(strict_types=1);

namespace Modules\Payroll\Contracts;

final readonly class PayslipSummary
{
    public function __construct(
        public string $ulid,
        public string $payslipNo,
        public string $entryUlid,
        public string $employeeUlid,
        public string $periodCode,
        public string $payDate,
        public int $grossCentavos,
        public int $netCentavos,
        public string $publishedAt,
    ) {}
}
