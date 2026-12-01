<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain;

/** ISBN-10 or ISBN-13 with its check digit. Spaces and hyphens are ignored (ADR 029 item 7). */
final class Isbn
{
    public static function isValid(string $value): bool
    {
        $isbn = strtoupper(str_replace([' ', '-'], '', $value));
        if (preg_match('/^\d{9}[\dX]$/', $isbn) === 1) {
            $sum = 0;
            for ($i = 0; $i < 10; $i++) {
                $digit = $isbn[$i] === 'X' ? 10 : (int) $isbn[$i];
                $sum += $digit * (10 - $i);
            }

            return $sum % 11 === 0;
        }
        if (preg_match('/^97[89]\d{10}$/', $isbn) === 1) {
            $sum = 0;
            for ($i = 0; $i < 13; $i++) {
                $sum += (int) $isbn[$i] * ($i % 2 === 0 ? 1 : 3);
            }

            return $sum % 10 === 0;
        }

        return false;
    }
}
