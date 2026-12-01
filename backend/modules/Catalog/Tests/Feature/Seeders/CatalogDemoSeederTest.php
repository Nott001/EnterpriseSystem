<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Database\Seeders\CatalogDemoSeeder;

it('seeds Food, Books and Pizza, published as version 1, on T01 and T02 without users', function (): void {
    $users = DB::table('iam_users')->count();

    app(CatalogDemoSeeder::class)->run();
    app(CatalogDemoSeeder::class)->run(); // runs once

    $profiles = DB::table('cat_profiles')->orderBy('name')->get(['ulid', 'name', 'published_version']);
    expect($profiles->pluck('name')->all())->toBe(['Books', 'Food', 'Pizza'])
        ->and($profiles->pluck('published_version')->unique()->all())->toBe([1])
        ->and(DB::table('cat_terminals')->orderBy('code')->pluck('code')->all())->toBe(['T01', 'T02'])
        ->and(DB::table('cat_terminal_users')->count())->toBe(0)
        ->and(DB::table('iam_users')->count())->toBe($users);

    $food = app(CatalogReader::class)->priceLine((string) $profiles[1]->ulid, 1, (string) DB::table('cat_products')->where('sku', 'MEAL-BFA')->value('ulid'), []);
    expect($food->unitPriceCentavos)->toBe(9130)
        ->and(DB::table('cat_products')->where('sku', 'BND-FDB')->first(['base_price_centavos', 'bundle_discount_ppm']))
        ->toEqual((object) ['base_price_centavos' => 100000, 'bundle_discount_ppm' => 200000]);

    $pizza = (string) DB::table('cat_products')->where('sku', 'PZ-MARG')->value('ulid');
    $large = (string) DB::table('cat_modifier_options')->join('cat_modifier_groups', 'cat_modifier_groups.id', '=', 'cat_modifier_options.group_id')
        ->join('cat_products', 'cat_products.id', '=', 'cat_modifier_groups.product_id')->where('cat_products.sku', 'PZ-MARG')
        ->where('cat_modifier_options.name', 'L')->value('cat_modifier_options.ulid');
    expect(app(CatalogReader::class)->priceLine((string) $profiles[2]->ulid, 1, $pizza, [$large])->unitPriceCentavos)->toBe(29900 + 12000);
});

it('refuses to run in production', function (): void {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => app(CatalogDemoSeeder::class)->run())->toThrow(RuntimeException::class);
    expect(DB::table('cat_profiles')->count())->toBe(0);
});
