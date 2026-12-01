<?php

declare(strict_types=1);

use Modules\Catalog\Domain\Problem;
use Modules\Catalog\Domain\PublishValidator;

/** @param array<string, mixed> $overrides @return array<string, mixed> */
function draftItem(array $overrides = []): array
{
    return array_merge([
        'product_id' => '01KB0PRODUCT00000000000001', 'type' => 'item', 'sku' => 'MEAL-A', 'name' => 'Breakfast Meal A',
        'active' => true, 'price_centavos' => 9130, 'tile_color' => null, 'attributes' => null,
        'modifier_groups' => [], 'components' => [],
    ], $overrides);
}

/** @param array<string, mixed> $profile @param list<array<string, mixed>> $pages @param list<array<string, mixed>> $discounts */
function draft(array $profile = [], ?array $pages = null, array $discounts = []): array
{
    return [
        'profile' => array_merge([
            'name' => 'Food', 'theme_color' => '#1F4E79', 'tax_mode' => 'none', 'vat_ppm' => 120000,
            'payment_methods' => ['CASH'], 'attribute_schema' => [],
        ], $profile),
        'discount_types' => $discounts,
        'pages' => $pages ?? [['name' => 'Meals', 'items' => [draftItem()]]],
    ];
}

/** @param list<Problem> $problems @return list<string> */
function problemPaths(array $problems): array
{
    return array_map(fn (Problem $p) => $p->path, $problems);
}

it('accepts a complete draft', function (): void {
    expect(PublishValidator::validate(draft()))->toBe([]);
});

it('needs at least one subpage', function (): void {
    expect(problemPaths(PublishValidator::validate(draft(pages: []))))->toBe(['pages']);
});

it('flags archived products, zero prices and low-contrast colours with their paths', function (): void {
    $problems = PublishValidator::validate(draft(['theme_color' => '#FFD700'], [['name' => 'Meals', 'items' => [
        draftItem(['active' => false]),
        draftItem(['price_centavos' => 0, 'tile_color' => '#EEEEEE']),
    ]]]));

    expect(problemPaths($problems))->toBe([
        'profile.theme_color', 'pages.0.items.0.product_id', 'pages.0.items.1.price_centavos', 'pages.0.items.1.tile_color',
    ])->and($problems[0]->code)->toBe('CATALOG_THEME_CONTRAST');
});

it('flags a required modifier group without options', function (): void {
    $item = draftItem(['modifier_groups' => [
        ['name' => 'Size', 'min_select' => 1, 'max_select' => 1, 'options' => []],
        ['name' => 'Add-ons', 'min_select' => 0, 'max_select' => 3, 'options' => []],
    ]]);

    expect(problemPaths(PublishValidator::validate(draft(pages: [['name' => 'Pizza', 'items' => [$item]]]))))
        ->toBe(['pages.0.items.0.modifier_groups.0']);
});

it('flags an invalid ISBN attribute', function (): void {
    $schema = [['key' => 'isbn', 'label' => 'ISBN', 'type' => 'text', 'format' => 'isbn']];
    $item = draftItem(['attributes' => ['isbn' => '978-0-306-40615-8']]);

    $problems = PublishValidator::validate(draft(['attribute_schema' => $schema], [['name' => 'Fiction', 'items' => [$item]]]));

    expect(problemPaths($problems))->toBe(['pages.0.items.0.attributes.isbn'])
        ->and($problems[0]->message)->toBe('Breakfast Meal A: ISBN must be a valid ISBN-10 or ISBN-13.');
});

it('refuses the statutory senior/PWD discount without VAT-inclusive pricing, and inactive discount types', function (): void {
    $statutory = ['code' => 'SENIOR_PWD_STATUTORY', 'kind' => 'statutory_senior_pwd', 'active' => true];
    $inactive = ['code' => 'REGULAR', 'kind' => 'percent_line', 'active' => false];

    $problems = PublishValidator::validate(draft(discounts: [$statutory, $inactive]));

    expect(problemPaths($problems))->toBe(['discount_types.0', 'discount_types.1'])
        ->and($problems[0]->code)->toBe('CATALOG_DISCOUNT_INCOMPATIBLE_TAX_MODE')
        ->and(PublishValidator::validate(draft(['tax_mode' => 'vat_inclusive'], discounts: [$statutory])))->toBe([]);
});

it('flags a bundle without components or with an archived component', function (): void {
    $empty = draftItem(['type' => 'bundle', 'name' => 'Bucket']);
    $stale = draftItem(['type' => 'bundle', 'name' => 'Bucket', 'components' => [['name' => 'Chicken', 'active' => false]]]);

    expect(problemPaths(PublishValidator::validate(draft(pages: [['name' => 'B', 'items' => [$empty, $stale]]]))))
        ->toBe(['pages.0.items.0.components', 'pages.0.items.1.components.0']);
});

it('requires cash among the payment methods', function (): void {
    expect(problemPaths(PublishValidator::validate(draft(['payment_methods' => ['CARD_EXTERNAL']]))))->toBe(['profile.payment_methods']);
});
