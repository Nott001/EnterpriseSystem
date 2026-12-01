<?php

declare(strict_types=1);

namespace Modules\Sales\Domain;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Math;

/** Cash denominations counted at shift close (spec 09 §4; the ₱20 bill and coin share one count, ADR 030 item 7). */
final class Denominations
{
    public const ALL = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 100, 25];

    public const MAX_COUNT = 100000;

    /** @param  array<int, int>  $counts  denomination centavos => count */
    public static function total(array $counts): int
    {
        $total = 0;
        foreach ($counts as $denomination => $count) {
            if (! in_array($denomination, self::ALL, true)) {
                throw new DomainRuleViolation('DENOMINATION_INVALID', 'Count only the listed notes and coins.', ['denomination' => $denomination]);
            }
            if ($count < 0 || $count > self::MAX_COUNT) {
                throw new DomainRuleViolation('COUNT_OUT_OF_RANGE', 'Enter a count from 0 to '.self::MAX_COUNT.'.', ['denomination' => $denomination]);
            }
            $total = Math::checked($total + $denomination * $count);
        }

        return $total;
    }
}
