<?php

declare(strict_types=1);

namespace Modules\Employees\Domain;

/** Philippine government IDs kept on an employee (spec 07 §2). */
enum GovernmentIdKind: string
{
    case Sss = 'sss';
    case Tin = 'tin';
    case PhilHealth = 'philhealth';
    case PagIbig = 'pagibig';

    /** @return list<int> Accepted digit counts. */
    public function lengths(): array
    {
        return match ($this) {
            self::Sss => [10],
            self::Tin => [9, 12],
            self::PhilHealth, self::PagIbig => [12],
        };
    }

    /** @return list<int> Group sizes for display, per digit count. */
    public function groups(int $length): array
    {
        return match ($this) {
            self::Sss => [2, 7, 1],
            self::Tin => $length === 12 ? [3, 3, 3, 3] : [3, 3, 3],
            self::PhilHealth => [2, 9, 1],
            self::PagIbig => [4, 4, 4],
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Sss => 'Enter the SSS number as ##-#######-# (10 digits).',
            self::Tin => 'Enter the TIN as ###-###-### or ###-###-###-### (9 or 12 digits).',
            self::PhilHealth => 'Enter the PhilHealth number as ##-#########-# (12 digits).',
            self::PagIbig => 'Enter the Pag-IBIG MID as ####-####-#### (12 digits).',
        };
    }
}
