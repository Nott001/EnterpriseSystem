<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Runs;

enum EntryStatus: string
{
    case Draft = 'draft';
    case Computed = 'computed';
    case Error = 'error';
}
