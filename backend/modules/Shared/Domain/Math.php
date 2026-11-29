<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

/**
 * Integer arithmetic for money, rates and hours (01 §5, ADR 002). Every division
 * rounds half away from zero. Nothing here ever produces or accepts a float: a result
 * that does not fit in a PHP int throws instead of silently losing precision.
 */
final class Math
{
    public static function divRoundHalfUp(int $num, int $den): int
    {
        if ($den === 0) {
            throw new \DivisionByZeroError('Division by zero');
        }
        if ($num === PHP_INT_MIN && $den === -1) {
            throw self::overflow();
        }

        $quotient = intdiv($num, $den);
        $remainder = $num % $den;
        if ($remainder === 0) {
            return $quotient;
        }

        // Round away from zero when |r| >= |den| - |r|. Compared as non-positive
        // magnitudes so that neither 2*|r| nor |PHP_INT_MIN| is ever computed.
        $negRemainder = $remainder > 0 ? -$remainder : $remainder;
        $negDen = $den > 0 ? -$den : $den;
        if ($negRemainder <= $negDen - $negRemainder) {
            // |den| >= 2 here, so |quotient| + 1 always fits.
            $quotient += ($num < 0) === ($den < 0) ? 1 : -1;
        }

        return $quotient;
    }

    /** (a × b) / den, rounded half away from zero; throws if a × b overflows. */
    public static function mulDivRoundHalfUp(int $a, int $b, int $den): int
    {
        if ($den === 0) {
            throw new \DivisionByZeroError('Division by zero');
        }

        return self::divRoundHalfUp(self::checked($a * $b), $den);
    }

    /**
     * Guards the result of an int `+`, `-` or `*`: PHP silently turns an overflowing
     * result into a float, which must never reach money math.
     */
    public static function checked(int|float $result): int
    {
        if (! is_int($result)) {
            throw self::overflow();
        }

        return $result;
    }

    private static function overflow(): \OverflowException
    {
        return new \OverflowException('Arithmetic overflow');
    }
}
