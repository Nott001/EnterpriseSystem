<?php

declare(strict_types=1);

use Modules\Catalog\Domain\ThemeContrast;

it('computes the WCAG contrast against white', function (string $colour, float $ratio): void {
    expect(round(ThemeContrast::ratioAgainstWhite($colour), 2))->toBe($ratio);
})->with([
    'black' => ['#000000', 21.0],
    'white' => ['#FFFFFF', 1.0],
    'mid grey' => ['#767676', 4.54],
    'lower case hex' => ['#1f4e79', 8.66],
]);

it('passes colours at 4.5:1 or more and rejects lighter ones or bad input', function (): void {
    expect(ThemeContrast::passes('#767676'))->toBeTrue()
        ->and(ThemeContrast::passes('#777777'))->toBeFalse()
        ->and(ThemeContrast::passes('#FFD700'))->toBeFalse()
        ->and(ThemeContrast::passes('red'))->toBeFalse()
        ->and(ThemeContrast::passes('#12345'))->toBeFalse();
});
