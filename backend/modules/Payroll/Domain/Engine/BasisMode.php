<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

/** How contributions are spread over a month's cut-offs (spec 10 §2.3). */
enum BasisMode: string
{
    case Period = 'period';
    case MonthlyProjected = 'monthly_projected';
}
