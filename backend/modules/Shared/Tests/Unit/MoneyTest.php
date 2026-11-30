<?php

declare(strict_types=1);

use Modules\Shared\Domain\Money;
use Modules\Shared\Domain\Rate;

it('computes the spec acceptance chain', function (): void {
    expect((new Money(19100))->multiplyQty(3)->applyRate(new Rate(300000))->centavos)->toBe(17190);
});

it('is immutable', function (): void {
    $original = new Money(19100);

    $original->multiplyQty(3);
    $original->add(new Money(1));
    $original->subtract(new Money(1));
    $original->applyRate(new Rate(300000));

    expect($original->centavos)->toBe(19100);
});

it('adds and subtracts', function (): void {
    expect((new Money(150))->add(new Money(25))->centavos)->toBe(175)
        ->and((new Money(150))->subtract(new Money(200))->centavos)->toBe(-50);
});

it('has a zero', function (): void {
    expect(Money::zero()->centavos)->toBe(0)
        ->and(Money::zero()->isNegative())->toBeFalse();
});

it('knows when it is negative', function (): void {
    expect((new Money(-1))->isNegative())->toBeTrue()
        ->and((new Money(1))->isNegative())->toBeFalse();
});

it('multiplies by a negative quantity (returns)', function (): void {
    expect((new Money(250))->multiplyQty(-2)->centavos)->toBe(-500);
});

it('throws OverflowException when add overflows', function (): void {
    (new Money(PHP_INT_MAX))->add(new Money(1));
})->throws(OverflowException::class, 'Arithmetic overflow');

it('throws OverflowException when subtract overflows', function (): void {
    (new Money(PHP_INT_MIN))->subtract(new Money(1));
})->throws(OverflowException::class, 'Arithmetic overflow');

it('throws OverflowException when multiplyQty overflows', function (): void {
    (new Money(PHP_INT_MAX))->multiplyQty(2);
})->throws(OverflowException::class, 'Arithmetic overflow');

it('throws OverflowException when applyRate overflows (Review Focus 4)', function (): void {
    (new Money(PHP_INT_MAX))->applyRate(new Rate(500000));
})->throws(OverflowException::class, 'Arithmetic overflow');

it('formats as Philippine pesos', function (int $centavos, string $expected): void {
    expect((new Money($centavos))->format())->toBe($expected);
})->with([
    'positive' => [123450, '₱1,234.50'],
    'negative' => [-123450, '-₱1,234.50'],
    'zero' => [0, '₱0.00'],
    'centavos only' => [5, '₱0.05'],
    'negative centavos only' => [-5, '-₱0.05'],
    'one million' => [100000000, '₱1,000,000.00'],
    'no grouping below 1000' => [99999, '₱999.99'],
    'PHP_INT_MAX' => [PHP_INT_MAX, '₱92,233,720,368,547,758.07'],
    'PHP_INT_MIN' => [PHP_INT_MIN, '-₱92,233,720,368,547,758.08'],
]);
