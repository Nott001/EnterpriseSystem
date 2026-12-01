<?php

declare(strict_types=1);

use Tests\Fixtures\RandomPosCarts;
use Tests\Support\Fixtures;

it('keeps shared/fixtures/pos/random-carts.json in step with the seeded generator and the PHP calculator', function (): void {
    $file = array_map(fn (array $c) => [$c[0], $c[1]], Fixtures::load('pos/random-carts'));
    $fresh = [];
    foreach (RandomPosCarts::cases() as $case) {
        $fresh[$case['name']] = [$case['input'], $case['expected']];
    }

    expect($file)->toEqual($fresh);
});

it('covers both successful sales and broken rules', function (): void {
    $errors = array_filter(RandomPosCarts::cases(), fn (array $c) => isset($c['expected']['error']));

    expect(count($errors))->toBeGreaterThan(10)->toBeLessThan(count(RandomPosCarts::cases()) - 50);
});
