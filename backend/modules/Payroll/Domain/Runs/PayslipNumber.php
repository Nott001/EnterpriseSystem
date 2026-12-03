<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Runs;

/** `PS-{period_code}-{employee_no}` (spec 10 §3). */
final class PayslipNumber
{
    public static function for(string $periodCode, string $employeeNo): string
    {
        return 'PS-'.$periodCode.'-'.$employeeNo;
    }
}
