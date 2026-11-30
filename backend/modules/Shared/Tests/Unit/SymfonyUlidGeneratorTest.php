<?php

declare(strict_types=1);

use Modules\Shared\Domain\Ulid;
use Modules\Shared\Infrastructure\SymfonyUlidGenerator;

it('generates valid, unique ULIDs', function (): void {
    $generator = new SymfonyUlidGenerator;
    $values = array_map(fn (): string => (string) $generator->generate(), range(1, 100));

    expect(array_unique($values))->toHaveCount(100);
    foreach ($values as $value) {
        expect(Ulid::isValid($value))->toBeTrue();
    }
});
