<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Loans;

enum LoanStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Closed = 'closed';
}
