<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\Support\CatalogApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, CatalogApi::class);

beforeEach(fn () => $this->signInAs(['ADMIN']));

function discountId(string $code): string
{
    return (string) DB::table('cat_discount_types')->where('code', $code)->value('ulid');
}

it('creates a profile with defaults and a free slug', function (): void {
    $a = $this->profile(['name' => 'Food']);
    $b = $this->profile(['name' => 'Food']);

    expect($a)->toMatchArray(['slug' => 'food', 'status' => 'active', 'tax_mode' => 'none', 'vat_ppm' => 120000, 'payment_methods' => ['CASH'],
        'published_version' => null, 'has_unpublished_changes' => true, 'attribute_schema' => []])
        ->and($b['slug'])->toBe('food-2');
});

it('refuses a low-contrast theme with CATALOG_THEME_CONTRAST', function (): void {
    $profile = $this->profile();

    $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['theme_color' => '#FFD700'], ['If-Match' => $profile['etag']])
        ->assertStatus(422)->assertJsonPath('code', 'CATALOG_THEME_CONTRAST')->assertJsonPath('errors.theme_color.0', fn ($m) => is_string($m));
});

it('saves a custom field schema and reports schema problems by path', function (): void {
    $profile = $this->profile(['name' => 'Books']);
    $schema = [
        ['key' => 'author', 'label' => 'Author', 'type' => 'text', 'required' => true, 'show_on_tile' => true],
        ['key' => 'isbn', 'label' => 'ISBN', 'type' => 'text', 'format' => 'isbn', 'max_length' => 17],
    ];

    $saved = $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['attribute_schema' => $schema], ['If-Match' => $profile['etag']])
        ->assertOk()->json('data');
    expect($saved['attribute_schema'][1])->toMatchArray(['key' => 'isbn', 'format' => 'isbn', 'max_length' => 17]);

    $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['attribute_schema' => [['key' => 'ISBN', 'label' => 'x', 'type' => 'regex']]], ['If-Match' => $saved['etag']])
        ->assertStatus(422)->assertJsonPath('errors', fn ($e) => isset($e['attribute_schema.0.key'], $e['attribute_schema.0.type']));
});

it('allows the statutory discount only with VAT-inclusive pricing', function (): void {
    $profile = $this->profile();

    $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['discount_type_ids' => [discountId('SENIOR_PWD_STATUTORY')]], ['If-Match' => $profile['etag']])
        ->assertStatus(422)->assertJsonPath('code', 'CATALOG_DISCOUNT_INCOMPATIBLE_TAX_MODE');
    $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['tax_mode' => 'vat_inclusive', 'discount_type_ids' => [discountId('SENIOR_PWD_STATUTORY'), discountId('SENIOR')]], ['If-Match' => $profile['etag']])
        ->assertOk()->assertJsonCount(2, 'data.discount_type_ids');
});

it('adds, renames, reorders and deletes pages, bumping the profile ETag each time', function (): void {
    $profile = $this->profile();
    $meals = $this->page($profile['id'], ['name' => 'Meals', 'layout' => ['columns' => 3]]);
    $drinks = $this->page($profile['id'], ['name' => 'Drinks']);
    $bundles = $this->page($profile['id'], ['name' => 'Bundles']);
    expect($meals['layout'])->toBe(['columns' => 3, 'tile_size' => 'M', 'show_images' => true, 'show_prices' => true]);

    $etag = $this->profileEtag($profile['id']);
    $this->putJson("/api/v1/catalog/profiles/{$profile['id']}/pages/order", ['page_ids' => [$bundles['id'], $meals['id'], $drinks['id']]])
        ->assertOk()->assertJsonPath('data.pages.*.name', ['Bundles', 'Meals', 'Drinks']);
    expect($this->profileEtag($profile['id']))->not->toBe($etag);
    $this->putJson("/api/v1/catalog/profiles/{$profile['id']}/pages/order", ['page_ids' => [$meals['id']]])->assertStatus(422);

    $this->patchJson("/api/v1/catalog/pages/{$drinks['id']}", ['name' => 'Cold drinks'], ['If-Match' => $drinks['etag']])->assertOk()->assertJsonPath('data.name', 'Cold drinks');
    $this->patchJson("/api/v1/catalog/pages/{$meals['id']}", ['layout' => ['columns' => 9]], ['If-Match' => $meals['etag']])->assertStatus(422);
    $this->deleteJson("/api/v1/catalog/pages/{$bundles['id']}", [], ['If-Match' => $bundles['etag']])
        ->assertOk()->assertJsonPath('data.pages.*.name', ['Meals', 'Cold drinks'])->assertJsonPath('data.pages.*.sort', [0, 1]);
});

it('places items, shares the price override and custom values across the profile, and keeps tile colours per placement', function (): void {
    $profile = $this->profile();
    $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['attribute_schema' => [['key' => 'spicy', 'label' => 'Spicy', 'type' => 'select', 'options' => ['Mild', 'Hot']]]], ['If-Match' => $profile['etag']])->assertOk();
    $meals = $this->page($profile['id']);
    $popular = $this->page($profile['id'], ['name' => 'Popular']);
    $wings = $this->product(['name' => 'Wings']);

    $this->placeItems($popular, [['product_id' => $wings['id'], 'tile_color' => '#7A1F1F']])->assertOk();
    $this->placeItems($meals, [['product_id' => $wings['id'], 'price_override_centavos' => 15000, 'attributes' => ['spicy' => 'Hot']]])
        ->assertOk()->assertJsonPath('data.items.0.price_override_centavos', 15000);

    $popularItems = collect($this->getJson("/api/v1/catalog/profiles/{$profile['id']}/pages")->json('data'))->firstWhere('name', 'Popular')['items'];
    expect($popularItems[0])->toMatchArray(['price_override_centavos' => 15000, 'tile_color' => '#7A1F1F', 'attributes' => ['spicy' => 'Hot']]);
});

it('refuses bad placements with field paths', function (): void {
    $profile = $this->profile();
    $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['attribute_schema' => [['key' => 'isbn', 'label' => 'ISBN', 'type' => 'text', 'format' => 'isbn']]], ['If-Match' => $profile['etag']])->assertOk();
    $page = $this->page($profile['id']);
    $book = $this->product();

    $this->placeItems($page, [
        ['product_id' => '01KB0ZZZZZZZZZZZZZZZZZZZZZ'],
        ['product_id' => $book['id'], 'tile_color' => '#EEEEEE', 'attributes' => ['isbn' => '123']],
        ['product_id' => $book['id'], 'price_override_centavos' => 500],
    ])->assertStatus(422)->assertJsonPath('errors', fn ($e) => isset($e['items.0.product_id'], $e['items.1.tile_color'], $e['items.1.attributes.isbn'], $e['items.2']));
});

it('sets a product\'s custom values for a profile from the product editor', function (): void {
    ['profile' => $profile, 'product' => $product] = $this->publishableProfile();
    $etag = $this->profileEtag($profile['id']);
    $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['attribute_schema' => [['key' => 'author', 'label' => 'Author', 'type' => 'text']]], ['If-Match' => $etag])->assertOk();

    $this->putJson("/api/v1/catalog/profiles/{$profile['id']}/products/{$product['id']}/attributes", ['attributes' => ['author' => 'José Rizal']])
        ->assertOk()->assertJsonPath('data.usage.0.attributes.author', 'José Rizal');
    $this->putJson("/api/v1/catalog/profiles/{$profile['id']}/products/{$this->product()['id']}/attributes", ['attributes' => []])->assertNotFound();
});

it('removes values of a deleted custom field', function (): void {
    $profile = $this->profile();
    $saved = $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['attribute_schema' => [['key' => 'author', 'label' => 'Author', 'type' => 'text']]], ['If-Match' => $profile['etag']])->json('data');
    $page = $this->page($profile['id']);
    $this->placeItems($page, [['product_id' => $this->product()['id'], 'attributes' => ['author' => 'X']]])->assertOk();

    $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['attribute_schema' => []], ['If-Match' => $this->profileEtag($profile['id'])])->assertOk();

    expect(DB::table('cat_page_items')->value('attributes'))->toBeNull();
});

it('duplicates a profile deeply without terminals or publish history', function (): void {
    ['profile' => $profile] = $this->publishableProfile();
    $this->publish($profile['id'])->assertCreated();

    $copy = $this->postJson("/api/v1/catalog/profiles/{$profile['id']}/duplicate")->assertCreated()->json('data');

    expect($copy['name'])->toEndWith('(copy)')->and($copy['published_version'])->toBeNull()
        ->and($copy['pages'][0]['items'][0]['product']['id'])->toBe($this->getJson("/api/v1/catalog/profiles/{$profile['id']}")->json('data.pages.0.items.0.product.id'))
        ->and(DB::table('aud_logs')->where('action', 'profile.duplicated')->exists())->toBeTrue();
});

it('archives only profiles no terminal uses, refuses edits while archived, and unarchives', function (): void {
    $profile = $this->profile();
    $terminal = $this->terminal();
    $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/profiles", ['profiles' => [['profile_id' => $profile['id'], 'is_default' => true]]])->assertOk();

    $this->postJson("/api/v1/catalog/profiles/{$profile['id']}/archive")->assertStatus(409)->assertJsonPath('code', 'CATALOG_PROFILE_IN_USE');

    $spare = $this->profile();
    $this->postJson("/api/v1/catalog/profiles/{$spare['id']}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
    $this->postJson("/api/v1/catalog/profiles/{$spare['id']}/pages", ['name' => 'X'])->assertStatus(409)->assertJsonPath('code', 'CATALOG_PROFILE_ARCHIVED');
    $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/profiles", ['profiles' => [['profile_id' => $spare['id'], 'is_default' => true]]])->assertStatus(422);
    $this->postJson("/api/v1/catalog/profiles/{$spare['id']}/unarchive")->assertOk()->assertJsonPath('data.status', 'active');
    expect($this->getJson('/api/v1/catalog/profiles?filter[status]=archived')->json('data'))->toBe([]);
});

it('lets a read-only role read but not change the catalog', function (): void {
    $profile = $this->profile();
    $this->flushSession();
    $this->signInAs(['TEST_AUDITOR']);

    $this->getJson("/api/v1/catalog/profiles/{$profile['id']}")->assertOk();
    $this->getJson('/api/v1/catalog/products')->assertOk();
    $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['name' => 'X'], ['If-Match' => $profile['etag']])->assertForbidden();
});
