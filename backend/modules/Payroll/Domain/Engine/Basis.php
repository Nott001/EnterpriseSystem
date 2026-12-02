<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

/** The amount a contribution is computed on (spec 10 §2.2). */
enum Basis: string
{
    case Gross = 'gross';
    case Basic = 'basic';
}
