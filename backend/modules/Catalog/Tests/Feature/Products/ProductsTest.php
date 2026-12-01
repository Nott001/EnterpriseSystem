<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\Support\CatalogApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, CatalogApi::class);

beforeEach(fn () => $this->signInAs(['ADMIN']));

it('creates an item and a bundle with their defaults, and audits it', function (): void {
    $item = $this->product(['sku' => 'MEAL-A', 'name' => 'Breakfast Meal A', 'base_price_centavos' => 9130]);
    $bundle = $this->product(['type' => 'bundle', 'sku' => 'FDB', 'name' => 'Family Double Bucket', 'base_price_centavos' => 100000, 'bundle_discount_ppm' => 200000]);

    expect($item)->toMatchArray(['type' => 'item', 'sku' => 'MEAL-A', 'base_price_centavos' => 9130, 'bundle_discount_ppm' => null, 'discount_eligible' => true, 'active' => true])
        ->and($bundle)->toMatchArray(['type' => 'bundle', 'bundle_discount_ppm' => 200000, 'discount_eligible' => false])
        ->and(DB::table('aud_logs')->where('action', 'product.created')->count())->toBe(2);
});

it('refuses a taken SKU with 409 CATALOG_SKU_TAKEN', function (): void {
    $this->product(['sku' => 'DUP']);

    $this->postJson('/api/v1/catalog/products', ['type' => 'item', 'sku' => 'DUP', 'name' => 'Again', 'base_price_centavos' => 100])
        ->assertStatus(409)->assertJsonPath('code', 'CATALOG_SKU_TAKEN')->assertJsonPath('errors.sku.0', fn ($m) => is_string($m));
});

it('enforces the VAL-07 price bounds and unknown fields', function (array $body, string $field): void {
    $this->postJson('/api/v1/catalog/products', array_merge(['type' => 'item', 'sku' => 'X1', 'name' => 'X', 'base_price_centavos' => 100], $body))
        ->assertStatus(422)->assertJsonPath("errors.{$field}.0", fn ($m) => is_string($m));
})->with([
    'zero price' => [['base_price_centavos' => 0], 'base_price_centavos'],
    'above ten million pesos' => [['base_price_centavos' => 1_000_000_001], 'base_price_centavos'],
    'float price' => [['base_price_centavos' => 91.3], 'base_price_centavos'],
    'unknown field' => [['custom_attributes' => []], 'custom_attributes'],
    'bundle discount on an item' => [['bundle_discount_ppm' => 1000], 'bundle_discount_ppm'],
]);

it('audits a price change with before and after, and needs If-Match', function (): void {
    $product = $this->product(['base_price_centavos' => 9130]);

    $this->patchJson("/api/v1/catalog/products/{$product['id']}", ['base_price_centavos' => 9900])->assertStatus(428);
    $this->patchJson("/api/v1/catalog/products/{$product['id']}", ['base_price_centavos' => 9900], ['If-Match' => '"stale"'])->assertStatus(412);
    $this->patchJson("/api/v1/catalog/products/{$product['id']}", ['base_price_centavos' => 9900], ['If-Match' => $product['etag']])
        ->assertOk()->assertJsonPath('data.base_price_centavos', 9900);

    $row = DB::table('aud_logs')->where('action', 'product.updated')->first();
    expect(json_decode((string) $row->changes, true))->toEqual(['before' => ['base_price_centavos' => 9130], 'after' => ['base_price_centavos' => 9900]]);
});

it('archives on DELETE and never deletes, but refuses while an active bundle contains the item', function (): void {
    $chicken = $this->product(['sku' => 'CHK']);
    $bucket = $this->product(['type' => 'bundle', 'sku' => 'BKT', 'bundle_discount_ppm' => 150000]);
    $this->putJson("/api/v1/catalog/products/{$bucket['id']}/components", ['components' => [['product_id' => $chicken['id'], 'qty' => 8]]], ['If-Match' => $bucket['etag']])
        ->assertOk()->assertJsonPath('data.components.0.qty', 8);
    $chicken = $this->getJson("/api/v1/catalog/products/{$chicken['id']}")->json('data');

    $this->deleteJson("/api/v1/catalog/products/{$chicken['id']}", [], ['If-Match' => $chicken['etag']])
        ->assertStatus(409)->assertJsonPath('code', 'CATALOG_PRODUCT_IN_USE');

    $plain = $this->product();
    $this->deleteJson("/api/v1/catalog/products/{$plain['id']}", [], ['If-Match' => $plain['etag']])->assertOk()->assertJsonPath('data.active', false);
    expect(DB::table('cat_products')->where('ulid', $plain['id'])->exists())->toBeTrue()
        ->and(DB::table('aud_logs')->where('action', 'product.archived')->exists())->toBeTrue();
});

it('replaces modifier groups and audits them', function (): void {
    $pizza = $this->product(['sku' => 'PIZZA']);

    $response = $this->putJson("/api/v1/catalog/products/{$pizza['id']}/modifiers", ['groups' => [
        ['name' => 'Size', 'min_select' => 1, 'max_select' => 1, 'options' => [
            ['name' => 'S', 'price_delta_centavos' => 0], ['name' => 'M', 'price_delta_centavos' => 8000], ['name' => 'L', 'price_delta_centavos' => 12000],
        ]],
    ]], ['If-Match' => $pizza['etag']])->assertOk();

    expect($response->json('data.modifier_groups.0.options.*.price_delta_centavos'))->toBe([0, 8000, 12000])
        ->and(DB::table('aud_logs')->where('action', 'product.modifiers_replaced')->exists())->toBeTrue();
    $this->putJson("/api/v1/catalog/products/{$pizza['id']}/modifiers", ['groups' => [
        ['name' => 'Size', 'min_select' => 2, 'max_select' => 1, 'options' => []],
    ]], ['If-Match' => $response->json('meta.etag')])->assertStatus(422)->assertJsonPath('errors', fn ($e) => isset($e['groups.0.max_select']));
});

it('lets bundles contain items only', function (): void {
    $inner = $this->product(['type' => 'bundle', 'sku' => 'B1', 'bundle_discount_ppm' => 0]);
    $outer = $this->product(['type' => 'bundle', 'sku' => 'B2', 'bundle_discount_ppm' => 0]);
    $item = $this->product();

    $this->putJson("/api/v1/catalog/products/{$outer['id']}/components", ['components' => [['product_id' => $inner['id'], 'qty' => 1]]], ['If-Match' => $outer['etag']])
        ->assertStatus(422);
    $this->putJson("/api/v1/catalog/products/{$item['id']}/components", ['components' => []], ['If-Match' => $item['etag']])
        ->assertStatus(422)->assertJsonPath('errors.components.0', 'Only bundles have components.');
});

it('lists with prefix search, filters and paging', function (): void {
    $this->product(['sku' => 'PASTA', 'name' => 'Pasta Meal']);
    $this->product(['sku' => 'BRK-A', 'name' => 'Breakfast Meal A']);
    $this->product(['type' => 'bundle', 'sku' => 'FDB', 'name' => 'Family Double Bucket', 'bundle_discount_ppm' => 200000]);

    expect($this->getJson('/api/v1/catalog/products?q=pas')->json('data.*.sku'))->toBe(['PASTA'])
        ->and($this->getJson('/api/v1/catalog/products?filter[type]=bundle')->json('data.*.sku'))->toBe(['FDB'])
        ->and($this->getJson('/api/v1/catalog/products?sort=-base_price_centavos&page[size]=1')->json('meta.page.total_pages'))->toBe(3);
    $this->getJson('/api/v1/catalog/products?filter[type]=combo')->assertStatus(400);
});
