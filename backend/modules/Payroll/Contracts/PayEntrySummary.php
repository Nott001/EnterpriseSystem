<?php

declare(strict_types=1);

namespace Modules\Payroll\Contracts;

/** One employee's figures in a run, with the snapshots taken when the run was created. Money in centavos. */
final readonly class PayEntrySummary
{
    public function __construct(
        public string $ulid,
        public string $runUlid,
        public string $employeeUlid,
        public string $employeeNo,
        public string $employeeName,
        public string $departmentName,
        public string $positionTitle,
        public int $grossCentavos,
        public int $sssCentavos,
        public int $philhealthCentavos,
        public int $pagibigCentavos,
        public int $taxableCentavos,
        public int $taxCentavos,
        public int $loansCentavos,
        public int $otherDeductionsCentavos,
        public int $totalDeductionsCentavos,
        public int $netCentavos,
        public string $status,
        public int $basicHoursX100 = 0,
        public int $honorariumHoursX100 = 0,
        public int $otherHoursX100 = 0,
    ) {}
}
