<?php

declare(strict_types=1);

use Modules\Employees\Domain\HireAge;

it('computes whole years on a date, counting a 29 February birthday on 28 February in common years', function (string $birth, string $on, int $age): void {
    expect(HireAge::yearsOn(new DateTimeImmutable($birth), new DateTimeImmutable($on)))->toBe($age);
})->with([
    'day before birthday' => ['2008-06-15', '2026-06-14', 17],
    'on birthday' => ['2008-06-15', '2026-06-15', 18],
    'leap day, common year' => ['2008-02-29', '2026-02-28', 18],
    'leap day, day before' => ['2008-02-29', '2026-02-27', 17],
]);

it('checks the minimum age on the hire date', function (): void {
    expect(HireAge::isOldEnough(new DateTimeImmutable('2008-06-15'), new DateTimeImmutable('2026-06-15'), 18))->toBeTrue()
        ->and(HireAge::isOldEnough(new DateTimeImmutable('2008-06-15'), new DateTimeImmutable('2026-06-14'), 18))->toBeFalse();
});
