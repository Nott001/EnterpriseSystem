<?php

declare(strict_types=1);

namespace Modules\Employees\Domain;

/**
 * How an employee is named in lists and pickers: "Surname Suffix, First M." (the usual order in Philippine HR
 * records). The spec does not fix a format; this one sorts and scans by surname.
 */
final class PersonName
{
    public static function display(string $first, ?string $middle, string $surname, ?string $suffix): string
    {
        $family = trim($surname.' '.($suffix ?? ''));
        $initial = $middle !== null && trim($middle) !== '' ? ' '.mb_strtoupper(mb_substr(trim($middle), 0, 1, 'UTF-8'), 'UTF-8').'.' : '';

        return $family.', '.trim($first).$initial;
    }
}
