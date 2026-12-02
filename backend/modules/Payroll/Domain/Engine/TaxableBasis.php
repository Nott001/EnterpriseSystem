<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

enum TaxableBasis: string
{
    case Gross = 'gross';
    case GrossLessContributions = 'gross_less_contributions';
}
