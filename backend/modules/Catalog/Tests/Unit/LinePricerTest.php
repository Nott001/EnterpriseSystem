<?php

declare(strict_types=1);

use Modules\Catalog\Domain\LinePricer;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** @return array<string, mixed> */
function pizzaItem(): array
{
    return [
        'product_id' => 'P1', 'type' => 'item', 'sku' => 'PIZZA', 'name' => 'Pepperoni', 'price_centavos' => 39900,
        'bundle_discount_ppm' => null, 'discount_eligible' => true, 'components' => [],
        'modifier_groups' => [
            ['name' => 'Size', 'min_select' => 1, 'max_select' => 1, 'options' => [
                ['id' => 'S', 'name' => 'Small', 'price_delta_centavos' => 0],
                ['id' => 'M', 'name' => 'Medium', 'price_delta_centavos' => 8000],
                ['id' => 'L', 'name' => 'Large', 'price_delta_centavos' => 12000],
            ]],
            ['name' => 'Add-ons', 'min_select' => 0, 'max_select' => 2, 'options' => [
                ['id' => 'C', 'name' => 'Cheese', 'price_delta_centavos' => 2500],
                ['id' => 'H', 'name' => 'Ham', 'price_delta_centavos' => 3000],
                ['id' => 'O', 'name' => 'Olives', 'price_delta_centavos' => 2000],
            ]],
        ],
    ];
}

it('adds the chosen modifier deltas to the placement price', function (): void {
    $line = LinePricer::price(pizzaItem(), ['L', 'C', 'H']);

    expect($line->unitPriceCentavos)->toBe(39900 + 12000 + 2500 + 3000)
        ->and($line->basePriceCentavos)->toBe(39900)
        ->and(array_column($line->modifiers, 'name'))->toBe(['Large', 'Cheese', 'Ham']);
});

it('refuses selections outside each group\'s limits, unknown options and repeats', function (array $options): void {
    expect(fn () => LinePricer::price(pizzaItem(), $options))->toThrow(DomainRuleViolation::class);
})->with([
    'no size' => [[]],
    'two sizes' => [['S', 'M']],
    'three add-ons' => [['S', 'C', 'H', 'O']],
    'unknown option' => [['S', 'X']],
    'repeat' => [['S', 'C', 'C']],
]);

it('carries bundle data for the sales calculator', function (): void {
    $bundle = ['product_id' => 'B1', 'type' => 'bundle', 'sku' => 'FDB', 'name' => 'Family Double Bucket', 'price_centavos' => 100000,
        'bundle_discount_ppm' => 200000, 'discount_eligible' => false, 'modifier_groups' => [],
        'components' => [['product_id' => 'P9', 'sku' => 'CHK', 'name' => 'Chicken', 'qty' => 8]]];

    $line = LinePricer::price($bundle, []);

    expect($line->unitPriceCentavos)->toBe(100000)->and($line->bundleDiscountPpm)->toBe(200000)
        ->and($line->discountEligible)->toBeFalse()->and($line->components[0]['qty'])->toBe(8);
});
