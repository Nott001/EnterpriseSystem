<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Runs;

use Modules\Payroll\Domain\Engine\LineKind;

/**
 * The `sort` of an entry line: a band per kind plus the line's position within it, so compute can replace the
 * computed lines without renumbering the lines people entered (ADR 034 item 4).
 */
final class LineOrder
{
    public const MAX_PER_KIND = 20;

    public static function sort(LineKind $kind, int $index): int
    {
        return self::band($kind) + $index;
    }

    private static function band(LineKind $kind): int
    {
        return match ($kind) {
            LineKind::Earning => 0,
            LineKind::Adjustment => 100,
            LineKind::Contribution => 200,
            LineKind::Tax => 300,
            LineKind::Loan => 400,
            LineKind::Savings => 500,
            LineKind::Other => 600,
        };
    }
}
