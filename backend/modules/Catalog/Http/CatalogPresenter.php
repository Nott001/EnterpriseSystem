<?php

declare(strict_types=1);

namespace Modules\Catalog\Http;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Publishing\ProfilePublisher;
use Modules\Catalog\Infrastructure\Persistence\DiscountTypeRecord;
use Modules\Catalog\Infrastructure\Persistence\ModifierGroupRecord;
use Modules\Catalog\Infrastructure\Persistence\ModifierOptionRecord;
use Modules\Catalog\Infrastructure\Persistence\PageItemRecord;
use Modules\Catalog\Infrastructure\Persistence\PageRecord;
use Modules\Catalog\Infrastructure\Persistence\ProductRecord;
use Modules\Catalog\Infrastructure\Persistence\ProfileRecord;
use Modules\Catalog\Infrastructure\Persistence\ProfileVersionRecord;
use Modules\Catalog\Infrastructure\Persistence\TerminalRecord;
use Modules\Catalog\Infrastructure\PublishedImages;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Shared\Http\Concerns\HandlesETags;

/** Response shapes for the Catalog API. Internal ids never leave; ETags are "ulid:version" hashes (02 §5). */
final class CatalogPresenter
{
    use HandlesETags;

    public function __construct(
        private readonly ProfilePublisher $publisher,
        private readonly UserDirectory $users,
    ) {}

    public function etagOf(string $ulid, int $version): string
    {
        return $this->etag($ulid, $version);
    }

    /** @return array<string, mixed> */
    public function product(ProductRecord $p): array
    {
        return [
            'id' => $p->ulid, 'type' => $p->type, 'sku' => $p->sku, 'barcode' => $p->barcode, 'name' => $p->name,
            'description' => $p->description, 'base_price_centavos' => (int) $p->base_price_centavos,
            'bundle_discount_ppm' => $p->bundle_discount_ppm === null ? null : (int) $p->bundle_discount_ppm,
            'discount_eligible' => (bool) $p->discount_eligible, 'active' => (bool) $p->active, 'has_image' => $p->image_key !== null,
            'etag' => $this->etag($p->ulid, $p->version),
        ];
    }

    /** @return array<string, mixed> */
    public function productDetail(ProductRecord $p): array
    {
        $groups = ModifierGroupRecord::query()->where('product_id', $p->id)->orderBy('sort')->get();
        $options = ModifierOptionRecord::query()->whereIn('group_id', $groups->pluck('id')->all() ?: [0])->orderBy('sort')->get()->groupBy('group_id');
        $usage = DB::table('cat_page_items as i')->join('cat_pages as pg', 'pg.id', '=', 'i.page_id')->join('cat_profiles as pr', 'pr.id', '=', 'pg.profile_id')
            ->where('i.product_id', $p->id)->orderBy('pr.name')->orderBy('pg.sort')
            ->get(['pr.ulid', 'pr.name', 'pr.status', 'pr.attribute_schema', 'pg.name as page', 'i.price_override_centavos', 'i.attributes']);

        return $this->product($p) + [
            'modifier_groups' => $groups->map(fn (ModifierGroupRecord $g) => [
                'id' => $g->ulid, 'name' => $g->name, 'min_select' => $g->min_select, 'max_select' => $g->max_select,
                'options' => ($options[$g->id] ?? collect())->map(fn (ModifierOptionRecord $o) => [
                    'id' => $o->ulid, 'name' => $o->name, 'price_delta_centavos' => $o->price_delta_centavos, 'active' => $o->active,
                ])->values()->all(),
            ])->values()->all(),
            'components' => DB::table('cat_bundle_components as c')->join('cat_products as cp', 'cp.id', '=', 'c.product_id')
                ->where('c.bundle_id', $p->id)->orderBy('cp.name')->get(['cp.ulid', 'cp.sku', 'cp.name', 'cp.active', 'c.qty'])
                ->map(fn ($c) => ['product_id' => (string) $c->ulid, 'sku' => (string) $c->sku, 'name' => (string) $c->name, 'active' => (bool) $c->active, 'qty' => (int) $c->qty])
                ->values()->all(),
            'usage' => $usage->groupBy('ulid')->map(function (Collection $rows): array {
                /** @var \stdClass $first */
                $first = $rows->first();

                return [
                    'profile_id' => (string) $first->ulid,
                    'profile_name' => (string) $first->name,
                    'profile_status' => (string) $first->status,
                    'pages' => $rows->pluck('page')->unique()->values()->all(),
                    'price_override_centavos' => $first->price_override_centavos === null ? null : (int) $first->price_override_centavos,
                    'attributes' => $first->attributes === null ? (object) [] : (object) json_decode((string) $first->attributes, true),
                    'attribute_schema' => json_decode((string) $first->attribute_schema, true),
                ];
            })->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function discountType(DiscountTypeRecord $t): array
    {
        return [
            'id' => $t->ulid, 'code' => $t->code, 'name' => $t->name, 'kind' => $t->kind, 'rate_ppm' => (int) $t->rate_ppm,
            'requires_reference' => (bool) $t->requires_reference, 'active' => (bool) $t->active,
            'profile_count' => DB::table('cat_profile_discount_types')->where('discount_type_id', $t->id)->count(),
            'etag' => $this->etag($t->ulid, $t->version),
        ];
    }

    /** @return array<string, mixed> */
    public function profileSummary(ProfileRecord $p): array
    {
        $published = $p->published_version === null ? null
            : ProfileVersionRecord::query()->where('profile_id', $p->id)->where('version', $p->published_version)->first(['published_at']);

        return [
            'id' => $p->ulid, 'slug' => $p->slug, 'name' => $p->name, 'status' => $p->status, 'theme_color' => $p->theme_color,
            'has_logo' => $p->logo_key !== null, 'published_version' => $p->published_version,
            'published_at' => $published === null ? null : self::iso($published->published_at),
            'has_unpublished_changes' => $this->publisher->hasUnpublishedChanges($p),
            'page_count' => PageRecord::query()->where('profile_id', $p->id)->count(),
            'terminals' => DB::table('cat_terminal_profiles as tp')->join('cat_terminals as t', 't.id', '=', 'tp.terminal_id')
                ->where('tp.profile_id', $p->id)->orderBy('t.code')->get(['t.ulid', 't.code', 'tp.is_default'])
                ->map(fn ($t) => ['id' => (string) $t->ulid, 'code' => (string) $t->code, 'is_default' => (bool) $t->is_default])->values()->all(),
            'etag' => $this->etag($p->ulid, $p->version),
        ];
    }

    /** @return array<string, mixed> */
    public function profileDetail(ProfileRecord $p): array
    {
        return $this->profileSummary($p) + [
            'tax_mode' => $p->tax_mode, 'vat_ppm' => (int) $p->vat_ppm, 'payment_methods' => $p->payment_methods,
            'receipt_header' => $p->receipt_header, 'receipt_footer' => $p->receipt_footer, 'attribute_schema' => $p->attribute_schema,
            'discount_type_ids' => DB::table('cat_profile_discount_types as l')->join('cat_discount_types as d', 'd.id', '=', 'l.discount_type_id')
                ->where('l.profile_id', $p->id)->orderBy('d.code')->pluck('d.ulid')->all(),
            'pages' => PageRecord::query()->where('profile_id', $p->id)->orderBy('sort')->get()->map(fn (PageRecord $page) => $this->page($page))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function page(PageRecord $page): array
    {
        $items = PageItemRecord::query()->where('page_id', $page->id)->orderBy('position')->get();
        $products = ProductRecord::query()->whereIn('id', $items->pluck('product_id')->all() ?: [0])->get()->keyBy('id');

        return [
            'id' => $page->ulid, 'name' => $page->name, 'icon' => $page->icon, 'sort' => $page->sort, 'layout' => $page->layout,
            'items' => $items->map(function (PageItemRecord $item) use ($products): array {
                /** @var ProductRecord $product */
                $product = $products[$item->product_id];
                $attributes = $item->getAttribute('attributes');

                return [
                    'position' => $item->position,
                    'product' => [
                        'id' => $product->ulid, 'type' => $product->type, 'sku' => $product->sku, 'name' => $product->name,
                        'base_price_centavos' => (int) $product->base_price_centavos, 'active' => (bool) $product->active, 'has_image' => $product->image_key !== null,
                    ],
                    'price_override_centavos' => $item->price_override_centavos,
                    'tile_color' => $item->tile_color,
                    'attributes' => is_array($attributes) && $attributes !== [] ? $attributes : (object) [],
                ];
            })->values()->all(),
            'etag' => $this->etag($page->ulid, $page->version),
        ];
    }

    /** @return array<string, mixed> */
    public function version(ProfileVersionRecord $v, bool $withSnapshot): array
    {
        return [
            'version' => $v->version, 'published_at' => self::iso($v->published_at), 'published_by' => [
                'id' => $v->published_by, 'display_name' => $this->users->displayNames([$v->published_by])[$v->published_by] ?? null,
            ],
            'note' => $v->note, 'snapshot_hash' => $v->snapshot_hash,
        ] + ($withSnapshot ? ['snapshot' => PublishedImages::one($v->snapshot)] : []);
    }

    /** @return array<string, mixed> */
    public function terminal(TerminalRecord $t): array
    {
        $userIds = array_values(array_map(strval(...), DB::table('cat_terminal_users')->where('terminal_id', $t->id)->pluck('user_ulid')->all()));
        $names = $this->users->displayNames($userIds);

        return [
            'id' => $t->ulid, 'code' => $t->code, 'name' => $t->name, 'location' => $t->location, 'active' => (bool) $t->active,
            'profiles' => DB::table('cat_terminal_profiles as tp')->join('cat_profiles as p', 'p.id', '=', 'tp.profile_id')
                ->where('tp.terminal_id', $t->id)->orderByDesc('tp.is_default')->orderBy('p.name')
                ->get(['p.ulid', 'p.name', 'p.status', 'p.published_version', 'tp.is_default'])
                ->map(fn ($p) => [
                    'id' => (string) $p->ulid, 'name' => (string) $p->name, 'status' => (string) $p->status,
                    'published_version' => $p->published_version === null ? null : (int) $p->published_version, 'is_default' => (bool) $p->is_default,
                ])->values()->all(),
            'users' => collect($userIds)->map(fn (string $u) => ['id' => $u, 'display_name' => $names[$u] ?? null])
                ->sortBy(fn (array $u) => $u['display_name'] ?? '')->values()->all(),
            'etag' => $this->etag($t->ulid, $t->version),
        ];
    }

    private static function iso(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }
}
