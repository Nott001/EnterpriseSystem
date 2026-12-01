<?php

declare(strict_types=1);

use Modules\Catalog\Domain\Isbn;

it('accepts valid ISBN-10 and ISBN-13, with hyphens and spaces', function (string $isbn): void {
    expect(Isbn::isValid($isbn))->toBeTrue();
})->with(['0-306-40615-2', '080442957X', '978-0-306-40615-7', '979 10 90636 07 1']);

it('rejects wrong check digits and other shapes', function (string $isbn): void {
    expect(Isbn::isValid($isbn))->toBeFalse();
})->with(['0-306-40615-3', '978-0-306-40615-8', 'X804429570', '977-0-306-40615-7', '12345', '']);
