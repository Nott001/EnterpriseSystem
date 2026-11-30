<?php

declare(strict_types=1);

use Modules\Shared\Domain\Math;

describe('divRoundHalfUp', function (): void {
    it('rounds half away from zero', function (int $num, int $den, int $expected): void {
        expect(Math::divRoundHalfUp($num, $den))->toBe($expected);
    })->with([
        'exact' => [6, 3, 2],
        'below half' => [7, 3, 2],
        'above half' => [8, 3, 3],
        'half positive' => [5, 2, 3],
        'half negative' => [-5, 2, -3],
        'half negative denominator' => [5, -2, -3],
        'half both negative' => [-7, -2, 4],
        'below half negative' => [-7, 3, -2],
        'above half negative' => [-8, 3, -3],
        'zero numerator' => [0, 7, 0],
    ]);

    it('throws on a zero denominator', function (): void {
        Math::divRoundHalfUp(1, 0);
    })->throws(DivisionByZeroError::class);

    it('handles PHP_INT_MAX without overflow (Review Focus 4)', function (): void {
        expect(Math::divRoundHalfUp(PHP_INT_MAX, 2))->toBe(4611686018427387904)
            ->and(Math::divRoundHalfUp(PHP_INT_MAX, PHP_INT_MAX))->toBe(1)
            ->and(Math::divRoundHalfUp(PHP_INT_MIN, 2))->toBe(intdiv(PHP_INT_MIN, 2))
            ->and(Math::divRoundHalfUp(PHP_INT_MIN, PHP_INT_MIN))->toBe(1);
    });

    it('rounds against a PHP_INT_MIN denominator without overflow', function (): void {
        // |den| = 2^63; half is 2^62.
        expect(Math::divRoundHalfUp(4611686018427387904, PHP_INT_MIN))->toBe(-1)
            ->and(Math::divRoundHalfUp(4611686018427387903, PHP_INT_MIN))->toBe(0)
            ->and(Math::divRoundHalfUp(-4611686018427387904, PHP_INT_MIN))->toBe(1)
            ->and(Math::divRoundHalfUp(PHP_INT_MAX, PHP_INT_MIN))->toBe(-1);
    });

    it('throws OverflowException when the quotient does not fit (PHP_INT_MIN / -1)', function (): void {
        Math::divRoundHalfUp(PHP_INT_MIN, -1);
    })->throws(OverflowException::class, 'Arithmetic overflow');
});

describe('mulDivRoundHalfUp', function (): void {
    it('multiplies then divides with half-away-from-zero rounding', function (int $a, int $b, int $den, int $expected): void {
        expect(Math::mulDivRoundHalfUp($a, $b, $den))->toBe($expected);
    })->with([
        '12.5% of 100' => [100, 125000, 1_000_000, 13],
        '12.5% of -100' => [-100, 125000, 1_000_000, -13],
        '30% of 57300' => [57300, 300000, 1_000_000, 17190],
        'zero rate' => [12345, 0, 1_000_000, 0],
    ]);

    it('throws on a zero denominator', function (): void {
        Math::mulDivRoundHalfUp(1, 1, 0);
    })->throws(DivisionByZeroError::class);

    it('throws OverflowException when the product exceeds PHP_INT_MAX (Review Focus 4)', function (): void {
        Math::mulDivRoundHalfUp(PHP_INT_MAX, 2, 3);
    })->throws(OverflowException::class, 'Arithmetic overflow');

    it('throws OverflowException when the product is below PHP_INT_MIN', function (): void {
        Math::mulDivRoundHalfUp(PHP_INT_MIN, 2, 3);
    })->throws(OverflowException::class, 'Arithmetic overflow');

    it('throws OverflowException for PHP_INT_MIN times -1', function (): void {
        Math::mulDivRoundHalfUp(PHP_INT_MIN, -1, 1);
    })->throws(OverflowException::class, 'Arithmetic overflow');

    it('accepts a product just inside the integer range', function (): void {
        expect(Math::mulDivRoundHalfUp(PHP_INT_MAX, 1, 1))->toBe(PHP_INT_MAX)
            ->and(Math::mulDivRoundHalfUp(4611686018427387904, -2, 1))->toBe(PHP_INT_MIN);
    });
});
