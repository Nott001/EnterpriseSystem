<?php

declare(strict_types=1);

namespace Modules\Employees\Domain;

/** Age at hire (spec 07 §2: age is derived, never stored). Dates are calendar dates; times are ignored. */
final class HireAge
{
    public static function yearsOn(\DateTimeImmutable $birthdate, \DateTimeImmutable $on): int
    {
        return self::wholeYears($birthdate, $on);
    }

    public static function isOldEnough(\DateTimeImmutable $birthdate, \DateTimeImmutable $hired, int $minimumAge): bool
    {
        return self::yearsOn($birthdate, $hired) >= $minimumAge;
    }

    private static function wholeYears(\DateTimeImmutable $birth, \DateTimeImmutable $on): int
    {
        [$by, $bm, $bd] = array_map('intval', explode('-', $birth->format('Y-m-d')));
        [$oy, $om, $od] = array_map('intval', explode('-', $on->format('Y-m-d')));
        // A 29 February birthday falls on 28 February in a common year.
        if ($bm === 2 && $bd === 29 && ! checkdate(2, 29, $oy)) {
            $bd = 28;
        }
        $years = $oy - $by;
        if ($om < $bm || ($om === $bm && $od < $bd)) {
            $years--;
        }

        return max(0, $years);
    }
}
