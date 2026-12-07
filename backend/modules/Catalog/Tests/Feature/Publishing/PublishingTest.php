<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Events\CatalogPublished;
use Modules\Catalog\Tests\Feature\Support\CatalogApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, CatalogApi::class);

beforeEach(fn () => $this->signInAs(['ADMIN']));

it('builds a profile with 3 subpages and 12 products, validates and publishes it without code (acceptance 1)', function (): void {
    $profile = $this->profile(['name' => 'Seafood']);
    foreach (['Fish', 'Shellfish', 'Sides'] as $name) {
        $page = $this->page($profile['id'], ['name' => $name]);
        $items = [];
        for ($i = 0; $i < 4; $i++) {
            $items[] = ['product_id' => $this->product(['name' => "{$name} {$i}"])['id']];
        }
        $this->placeItems($page, $items)->assertOk();
    }

    $this->postJson("/api/v1/catalog/profiles/{$profile['id']}/validate")->assertOk()->assertJsonPath('data', ['valid' => true, 'problems' => []]);
    $this->publish($profile['id'], 'Opening menu')->assertCreated()->assertJsonPath('data.version', 1)->assertJsonPath('data.note', 'Opening menu')
        ->assertJsonPath('data.profile.has_unpublished_changes', false);

    $snapshot = $this->getJson("/api/v1/catalog/profiles/{$profile['id']}/versions/1")->assertOk()->json('data.snapshot');
    expect($snapshot['pages'])->toHaveCount(3)->and(collect($snapshot['pages'])->sum(fn ($p) => count($p['items'])))->toBe(12);
});

it('fails publish with path-specific problems (acceptance 3)', function (): void {
    $empty = $this->profile();
    $this->publish($empty['id'])->assertStatus(422)->assertJsonPath('code', 'CATALOG_PUBLISH_INVALID')->assertJsonPath('problems.0.path', 'pages');

    $profile = $this->profile(['name' => 'Books']);
    $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", [
        'attribute_schema' => [['key' => 'isbn', 'label' => 'ISBN', 'type' => 'text', 'format' => 'isbn']],
    ], ['If-Match' => $profile['etag']])->assertOk();
    $page = $this->page($profile['id']);
    $archived = $this->product(['name' => 'Old book']);
    $this->deleteJson("/api/v1/catalog/products/{$archived['id']}", [], ['If-Match' => $archived['etag']])->assertOk();
    $pizza = $this->product(['name' => 'Pizza']);
    $this->putJson("/api/v1/catalog/products/{$pizza['id']}/modifiers", ['groups' => [['name' => 'Size', 'min_select' => 1, 'max_select' => 1, 'options' => []]]], ['If-Match' => $pizza['etag']])->assertOk();
    $book = $this->product(['name' => 'Noli']);
    $this->placeItems($page, [
        ['product_id' => $archived['id']],
        ['product_id' => $pizza['id']],
        ['product_id' => $book['id'], 'attributes' => ['isbn' => '978-0-306-40615-7']],
    ])->assertOk();
    DB::table('cat_page_items')->where('position', 2)->update(['attributes' => json_encode(['isbn' => '978-0-306-40615-8'])]);

    $paths = $this->publish($profile['id'])->assertStatus(422)->json('problems.*.path');
    expect($paths)->toBe(['pages.0.items.0.product_id', 'pages.0.items.1.modifier_groups.0', 'pages.0.items.2.attributes.isbn']);

    DB::table('cat_discount_types')->where('code', 'SENIOR_PWD_STATUTORY')->update(['active' => true]);
    $other = $this->publishableProfile()['profile'];
    DB::table('cat_profile_discount_types')->insert([
        'profile_id' => DB::table('cat_profiles')->where('ulid', $other['id'])->value('id'),
        'discount_type_id' => DB::table('cat_discount_types')->where('code', 'SENIOR_PWD_STATUTORY')->value('id'),
    ]);
    $this->publish($other['id'])->assertStatus(422)->assertJsonPath('problems.0', fn ($p) => $p['path'] === 'discount_types.0' && $p['code'] === 'CATALOG_DISCOUNT_INCOMPATIBLE_TAX_MODE');
});

it('needs re-auth and the current draft ETag to publish', function (): void {
    ['profile' => $profile] = $this->publishableProfile();

    $this->postJson("/api/v1/catalog/profiles/{$profile['id']}/publish", [], ['If-Match' => $this->profileEtag($profile['id'])])->assertStatus(401)
        ->assertJsonPath('code', 'REAUTH_REQUIRED');
    $this->satisfyReauth();
    $this->postJson("/api/v1/catalog/profiles/{$profile['id']}/publish", [], ['If-Match' => '"old"'])->assertStatus(412);
    $this->postJson("/api/v1/catalog/profiles/{$profile['id']}/publish")->assertStatus(428);
});

it('keeps history immutable: restoring version 3 and publishing creates version 5 (acceptance 4)', function (): void {
    ['profile' => $profile, 'page' => $page] = $this->publishableProfile();
    $names = [];
    for ($v = 1; $v <= 4; $v++) {
        $page = $this->getJson("/api/v1/catalog/profiles/{$profile['id']}/pages")->json('data.0');
        $this->patchJson("/api/v1/catalog/pages/{$page['id']}", ['name' => "Menu v{$v}"], ['If-Match' => $page['etag']])->assertOk();
        $this->publish($profile['id'])->assertCreated()->assertJsonPath('data.version', $v);
    }

    $this->postJson("/api/v1/catalog/profiles/{$profile['id']}/versions/3/restore", [], ['If-Match' => $this->profileEtag($profile['id'])])
        ->assertOk()->assertJsonPath('data.pages.0.name', 'Menu v3')->assertJsonPath('data.has_unpublished_changes', true);
    $this->publish($profile['id'])->assertCreated()->assertJsonPath('data.version', 5);

    expect($this->getJson("/api/v1/catalog/profiles/{$profile['id']}/versions")->json('data.*.version'))->toBe([5, 4, 3, 2, 1])
        ->and($this->getJson("/api/v1/catalog/profiles/{$profile['id']}/versions/4")->json('data.snapshot.pages.0.name'))->toBe('Menu v4')
        ->and(DB::table('aud_logs')->where('action', 'profile.restored')->exists())->toBeTrue();
});

it('audits every publish and dispatches CatalogPublished after commit', function (): void {
    Event::fake([CatalogPublished::class]);
    ['profile' => $profile] = $this->publishableProfile();

    $this->publish($profile['id'], 'First')->assertCreated();

    $row = DB::table('aud_logs')->where('action', 'catalog.published')->first();
    expect($row->reason)->toBe('First')->and(json_decode((string) $row->changes, true)['after']['published_version'])->toBe(1);
    Event::assertDispatched(CatalogPublished::class, fn (CatalogPublished $e) => $e->profileUlid === $profile['id'] && $e->version === 1);
});

it('flags unpublished changes when a global product price changes', function (): void {
    ['profile' => $profile, 'product' => $product] = $this->publishableProfile();
    $this->publish($profile['id'])->assertCreated();
    expect($this->getJson("/api/v1/catalog/profiles/{$profile['id']}")->json('data.has_unpublished_changes'))->toBeFalse();

    $product = $this->getJson("/api/v1/catalog/products/{$product['id']}")->json('data');
    $this->patchJson("/api/v1/catalog/products/{$product['id']}", ['base_price_centavos' => 12000], ['If-Match' => $product['etag']])->assertOk();

    expect($this->getJson("/api/v1/catalog/profiles/{$profile['id']}")->json('data.has_unpublished_changes'))->toBeTrue();
});

it('carries discount rates in the snapshot, so a rate change waits for the next publish', function (): void {
    ['profile' => $profile] = $this->publishableProfile();
    $senior = DB::table('cat_discount_types')->where('code', 'SENIOR')->value('ulid');
    $this->patchJson("/api/v1/catalog/profiles/{$profile['id']}", ['discount_type_ids' => [$senior]], ['If-Match' => $this->profileEtag($profile['id'])])->assertOk();
    $this->publish($profile['id'])->assertCreated();
    $type = $this->getJson("/api/v1/catalog/discount-types/{$senior}")->json('data');

    $this->patchJson("/api/v1/catalog/discount-types/{$senior}", ['rate_ppm' => 250000], ['If-Match' => $type['etag']])->assertOk();

    expect($this->getJson("/api/v1/catalog/profiles/{$profile['id']}/versions/1")->json('data.snapshot.discount_types.0.rate_ppm'))->toBe(300000)
        ->and(DB::table('aud_logs')->where('action', 'discount_type.updated')->value('changes'))->toContain('250000');
});

it('serves a published item\'s picture from the product as it is now, and the layout ETag follows it', function (): void {
    ['profile' => $profile, 'product' => $product] = $this->publishableProfile();
    $this->satisfyReauth();
    $this->publish($profile['id'])->assertCreated();
    $terminal = $this->terminal();
    DB::table('cat_terminal_profiles')->insert([
        'terminal_id' => DB::table('cat_terminals')->where('ulid', $terminal['id'])->value('id'),
        'profile_id' => DB::table('cat_profiles')->where('ulid', $profile['id'])->value('id'),
        'is_default' => true,
    ]);
    $reader = app(CatalogReader::class);
    $item = fn (array $snapshot) => $snapshot['pages'][0]['items'][0];

    $before = $reader->layoutForTerminal($terminal['id']);
    expect($item($before->profiles[0]['snapshot'])['has_image'])->toBeFalse();

    // A picture added after publishing shows without publishing again.
    DB::table('cat_products')->where('ulid', $product['id'])->update(['image_key' => 'products/demo']);
    $after = $reader->layoutForTerminal($terminal['id']);
    expect($item($after->profiles[0]['snapshot'])['has_image'])->toBeTrue()
        ->and($after->etag)->not->toBe($before->etag);
    expect($item($this->getJson("/api/v1/catalog/profiles/{$profile['id']}/versions/1")->assertOk()->json('data.snapshot'))['has_image'])->toBeTrue();
});
