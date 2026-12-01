<?php

declare(strict_types=1);

namespace Modules\Catalog\Tests\Feature\Support;

use Illuminate\Testing\TestResponse;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Tests\TestCase;

/**
 * Builds catalog data through the API, as an admin would (spec 08). Use from a test signed in with catalog.manage.
 *
 * @mixin TestCase
 */
trait CatalogApi
{
    private int $catalogCounter = 0;

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    protected function product(array $overrides = []): array
    {
        $n = ++$this->catalogCounter;

        return $this->postJson('/api/v1/catalog/products', array_merge([
            'type' => 'item', 'sku' => "ITEM-{$n}", 'name' => "Item {$n}", 'base_price_centavos' => 9130,
        ], $overrides))->assertCreated()->json('data');
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    protected function profile(array $overrides = []): array
    {
        $n = ++$this->catalogCounter;

        return $this->postJson('/api/v1/catalog/profiles', array_merge(['name' => "Profile {$n}"], $overrides))->assertCreated()->json('data');
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    protected function page(string $profileId, array $overrides = []): array
    {
        return $this->postJson("/api/v1/catalog/profiles/{$profileId}/pages", array_merge(['name' => 'Meals'], $overrides))->assertCreated()->json('data');
    }

    /** @param list<array<string, mixed>> $items */
    protected function placeItems(array $page, array $items): TestResponse
    {
        return $this->putJson("/api/v1/catalog/pages/{$page['id']}/items", ['items' => $items], ['If-Match' => $page['etag']]);
    }

    protected function profileEtag(string $profileId): string
    {
        return (string) $this->getJson("/api/v1/catalog/profiles/{$profileId}")->assertOk()->json('meta.etag');
    }

    protected function publish(string $profileId, ?string $note = null): TestResponse
    {
        $this->satisfyReauth();

        return $this->postJson("/api/v1/catalog/profiles/{$profileId}/publish", $note === null ? [] : ['note' => $note], ['If-Match' => $this->profileEtag($profileId)]);
    }

    /** A profile with one page and one product, ready to publish. @return array{profile: array<string, mixed>, page: array<string, mixed>, product: array<string, mixed>} */
    protected function publishableProfile(): array
    {
        $profile = $this->profile();
        $page = $this->page($profile['id']);
        $product = $this->product();
        $page = $this->placeItems($page, [['product_id' => $product['id']]])->assertOk()->json('data');

        return ['profile' => $profile, 'page' => $page, 'product' => $product];
    }

    /**
     * Runs $work signed in as $user (a fresh session), then signs $back in again.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    protected function actingAsUser(UserRecord $user, UserRecord $back, callable $work): mixed
    {
        $this->flushSession();
        $this->signInExisting($user);
        $result = $work();
        $this->flushSession();
        $this->signInExisting($back);

        return $result;
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    protected function terminal(array $overrides = []): array
    {
        $n = ++$this->catalogCounter;

        return $this->postJson('/api/v1/catalog/terminals', array_merge(['code' => sprintf('T%02d', $n), 'name' => "Till {$n}"], $overrides))->assertCreated()->json('data');
    }
}
