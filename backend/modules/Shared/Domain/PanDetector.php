<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

/**
 * VAL-08 / PCI-02: finds payment card numbers typed into free text. A candidate is a whole digit sequence of
 * 13–19 digits, with single spaces or dashes allowed between digits, that passes the Luhn check. Windows inside
 * longer runs are not checked: almost any long number would contain one that passes Luhn.
 */
final class PanDetector
{
    private const MIN_DIGITS = 13;

    private const MAX_DIGITS = 19;

    public static function containsPan(string $text): bool
    {
        preg_match_all('/\d(?:[ -]?\d)*/', $text, $matches);
        foreach ($matches[0] as $run) {
            $digits = preg_replace('/\D/', '', $run) ?? '';
            $length = strlen($digits);
            if ($length >= self::MIN_DIGITS && $length <= self::MAX_DIGITS && self::passesLuhn($digits)) {
                return true;
            }
        }

        return false;
    }

    private static function passesLuhn(string $digits): bool
    {
        $sum = 0;
        $double = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $d = (int) $digits[$i];
            if ($double) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
            $double = ! $double;
        }

        return $sum % 10 === 0;
    }
}
