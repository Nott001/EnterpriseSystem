<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Profiles;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\CatalogErrors;
use Modules\Catalog\Domain\AttributeSchema;
use Modules\Catalog\Domain\ThemeContrast;
use Modules\Catalog\Infrastructure\Persistence\PageItemRecord;
use Modules\Catalog\Infrastructure\Persistence\PageRecord;
use Modules\Catalog\Infrastructure\Persistence\ProductRecord;
use Modules\Catalog\Infrastructure\Persistence\ProfileRecord;
use Modules\Catalog\Infrastructure\Persistence\Versioned;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Subpages and their placements (spec 08 §2–3). Every change also bumps the profile's version, so the draft ETag
 * that Publish checks covers pages and items too (ADR 029 item 12). Page and item edits are draft-only and are not
 * audited one by one; the publish snapshot records them (ADR 029 item 16).
 *
 * A product's price override and custom values belong to the profile (spec 08 §2, ADR 029 item 6): saving them on
 * one placement writes them to every placement of that product in the profile. The tile colour stays per placement.
 */
final readonly class PageEditor
{
    public const MAX_PAGES = 30;

    public const MAX_ITEMS = 200;

    public const DEFAULT_LAYOUT = ['columns' => 4, 'tile_size' => 'M', 'show_images' => true, 'show_prices' => true];

    public function __construct(
        private TransactionManager $transactions,
        private Versioned $versioned,
        private UlidGenerator $ulids,
        private ProfileBuilder $profiles,
    ) {}

    /** @param array{name: string, icon?: string|null, layout?: array<string, mixed>} $input */
    public function create(ProfileRecord $profile, array $input): PageRecord
    {
        return $this->transactions->run(function () use ($profile, $input): PageRecord {
            $profile = $this->lockProfile($profile);
            if (PageRecord::query()->where('profile_id', $profile->id)->count() >= self::MAX_PAGES) {
                throw CatalogErrors::field('name', 'A profile can have at most '.self::MAX_PAGES.' subpages.');
            }
            $page = new PageRecord;
            $page->ulid = $this->ulids->generate()->value;
            $page->profile_id = $profile->id;
            $page->name = trim($input['name']);
            $page->icon = $input['icon'] ?? null;
            $page->sort = ((int) PageRecord::query()->where('profile_id', $profile->id)->max('sort')) + (PageRecord::query()->where('profile_id', $profile->id)->exists() ? 1 : 0);
            $page->layout = array_merge(self::DEFAULT_LAYOUT, $input['layout'] ?? []);
            $this->versioned->save($page);
            $this->versioned->touch($profile);

            return $page;
        });
    }

    /** @param array{name?: string, icon?: string|null, layout?: array<string, mixed>} $input */
    public function update(PageRecord $page, array $input): PageRecord
    {
        return $this->transactions->run(function () use ($page, $input): PageRecord {
            $profile = $this->lockProfile($this->profileOf($page));
            if (array_key_exists('name', $input)) {
                $page->name = trim((string) $input['name']);
            }
            if (array_key_exists('icon', $input)) {
                $page->icon = $input['icon'];
            }
            if (array_key_exists('layout', $input)) {
                $page->layout = array_merge($page->layout, (array) $input['layout']);
            }
            $this->versioned->save($page);
            $this->versioned->touch($profile);

            return $page;
        });
    }

    public function delete(PageRecord $page): ProfileRecord
    {
        return $this->transactions->run(function () use ($page): ProfileRecord {
            $profile = $this->lockProfile($this->profileOf($page));
            $updated = PageRecord::query()->whereKey($page->id)->where('version', $page->version)->delete(); // items cascade
            if ($updated !== 1) {
                throw new \Modules\Shared\Application\Exceptions\PreconditionFailed;
            }
            $this->renumber($profile);
            $this->versioned->touch($profile);

            return $profile;
        });
    }

    /** @param list<string> $pageUlids Every page of the profile, in the new order. */
    public function reorder(ProfileRecord $profile, array $pageUlids): ProfileRecord
    {
        return $this->transactions->run(function () use ($profile, $pageUlids): ProfileRecord {
            $profile = $this->lockProfile($profile);
            $pages = PageRecord::query()->where('profile_id', $profile->id)->get()->keyBy('ulid');
            $given = array_values(array_unique($pageUlids));
            if (count($given) !== count($pageUlids) || count($given) !== $pages->count() || array_diff($given, $pages->keys()->all()) !== []) {
                throw CatalogErrors::field('page_ids', 'List every subpage of this profile exactly once.');
            }
            foreach ($given as $sort => $ulid) {
                PageRecord::query()->where('profile_id', $profile->id)->where('ulid', $ulid)->update(['sort' => $sort]);
            }
            $this->versioned->touch($profile);

            return $profile;
        });
    }

    /**
     * Full replace of a page's placements; positions follow the list order.
     *
     * @param  list<array{product_id: string, price_override_centavos?: int|null, tile_color?: string|null, attributes?: array<string, mixed>|null}>  $items
     */
    public function replaceItems(PageRecord $page, array $items): PageRecord
    {
        return $this->transactions->run(function () use ($page, $items): PageRecord {
            $profile = $this->lockProfile($this->profileOf($page));
            $ulids = array_values(array_unique(array_column($items, 'product_id')));
            $products = ProductRecord::query()->whereIn('ulid', $ulids === [] ? [''] : $ulids)->pluck('id', 'ulid')->all();
            $schema = AttributeSchema::fromStored($profile->attribute_schema);
            $errors = [];
            $shared = [];
            foreach ($items as $i => $item) {
                $productUlid = $item['product_id'];
                if (! isset($products[$productUlid])) {
                    $errors["items.{$i}.product_id"] = ['This product does not exist.'];

                    continue;
                }
                $colour = $item['tile_color'] ?? null;
                if ($colour !== null && ! ThemeContrast::passes($colour)) {
                    $errors["items.{$i}.tile_color"] = ['Choose a darker colour: white text needs a contrast of at least 4.5:1.'];
                }
                $attributes = $item['attributes'] ?? null;
                foreach ($schema->check($attributes, "items.{$i}.attributes", enforceRequired: false) as $problem) {
                    $errors[$problem->path][] = $problem->message;
                }
                $profileWide = ['price_override_centavos' => $item['price_override_centavos'] ?? null, 'attributes' => $attributes === [] ? null : $attributes];
                if (isset($shared[$productUlid]) && $shared[$productUlid] !== $profileWide) {
                    $errors["items.{$i}"] = ['This product is placed twice with a different price or custom values. They are shared across the profile.'];
                }
                $shared[$productUlid] = $profileWide;
            }
            if ($errors !== []) {
                throw CatalogErrors::fields($errors);
            }

            PageItemRecord::query()->where('page_id', $page->id)->delete();
            foreach ($items as $position => $item) {
                $record = new PageItemRecord;
                $record->page_id = $page->id;
                $record->product_id = (int) $products[$item['product_id']];
                $record->position = $position;
                $record->price_override_centavos = $shared[$item['product_id']]['price_override_centavos'];
                $record->tile_color = isset($item['tile_color']) ? strtoupper($item['tile_color']) : null;
                $record->setAttribute('attributes', $shared[$item['product_id']]['attributes']);
                $record->save();
            }
            foreach ($shared as $productUlid => $values) {
                $this->writeProfileWide($profile, (int) $products[$productUlid], $values['price_override_centavos'], $values['attributes']);
            }
            $this->versioned->touch($page);
            $this->versioned->touch($profile);

            return $page;
        });
    }

    /**
     * The product editor's per-profile block (ADR 029 item 6): writes the values to every placement of the product
     * in the profile. Required fields are enforced at publish, not here.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function setProductAttributes(ProfileRecord $profile, ProductRecord $product, array $attributes): ProfileRecord
    {
        return $this->transactions->run(function () use ($profile, $product, $attributes): ProfileRecord {
            $profile = $this->lockProfile($profile);
            $placements = PageItemRecord::query()->where('product_id', $product->id)
                ->whereIn('page_id', PageRecord::query()->where('profile_id', $profile->id)->select('id'));
            $first = (clone $placements)->first();
            if ($first === null) {
                throw new NotFound('NOT_FOUND', 'This product is not placed on this profile.');
            }
            $errors = [];
            foreach (AttributeSchema::fromStored($profile->attribute_schema)->check($attributes, 'attributes', enforceRequired: false) as $problem) {
                $errors[$problem->path][] = $problem->message;
            }
            if ($errors !== []) {
                throw CatalogErrors::fields($errors);
            }
            $this->writeProfileWide($profile, $product->id, $first->price_override_centavos, $attributes === [] ? null : $attributes);
            $this->versioned->touch($profile);

            return $profile;
        });
    }

    /** @param array<string, mixed>|null $attributes */
    private function writeProfileWide(ProfileRecord $profile, int $productId, ?int $override, ?array $attributes): void
    {
        PageItemRecord::query()->where('product_id', $productId)
            ->whereIn('page_id', PageRecord::query()->where('profile_id', $profile->id)->select('id'))
            ->update([
                'price_override_centavos' => $override,
                'attributes' => $attributes === null ? null : json_encode($attributes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
    }

    private function profileOf(PageRecord $page): ProfileRecord
    {
        return ProfileRecord::query()->whereKey($page->profile_id)->first() ?? throw new NotFound;
    }

    /** Serialises draft edits of one profile and refuses archived profiles. */
    private function lockProfile(ProfileRecord $profile): ProfileRecord
    {
        $locked = ProfileRecord::query()->whereKey($profile->id)->lockForUpdate()->first() ?? throw new NotFound;
        $this->profiles->assertActive($locked);

        return $locked;
    }

    private function renumber(ProfileRecord $profile): void
    {
        foreach (PageRecord::query()->where('profile_id', $profile->id)->orderBy('sort')->orderBy('id')->get() as $sort => $page) {
            if ($page->sort !== $sort) {
                PageRecord::query()->whereKey($page->id)->update(['sort' => $sort]);
            }
        }
    }
}
