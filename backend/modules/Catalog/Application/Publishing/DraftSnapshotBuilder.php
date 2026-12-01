<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Publishing;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Infrastructure\Persistence\PageItemRecord;
use Modules\Catalog\Infrastructure\Persistence\PageRecord;
use Modules\Catalog\Infrastructure\Persistence\ProductRecord;
use Modules\Catalog\Infrastructure\Persistence\ProfileRecord;

/**
 * Builds the snapshot of a profile's current draft: the exact document Publish stores in cat_profile_versions and
 * terminals load. It holds no timestamps or row versions, so an unchanged draft always hashes the same
 * (ADR 029 item 10). Only active modifier options are included. Shape:
 *
 *   profile        {id, slug, name, theme_color, has_logo, tax_mode, vat_ppm, payment_methods, receipt_header,
 *                   receipt_footer, attribute_schema}
 *   discount_types [{id, code, name, kind, rate_ppm, requires_reference, active}]   (by code)
 *   pages          [{id, name, icon, layout, items: [{position, product_id, type, sku, barcode, name, description,
 *                   has_image, active, base_price_centavos, price_override_centavos, price_centavos,
 *                   bundle_discount_ppm, discount_eligible, tile_color, attributes,
 *                   modifier_groups: [{id, name, min_select, max_select, options: [{id, name, price_delta_centavos}]}],
 *                   components: [{product_id, sku, name, qty, active}]}]}]
 */
final class DraftSnapshotBuilder
{
    /** @return array<string, mixed> */
    public function build(ProfileRecord $profile): array
    {
        $pages = PageRecord::query()->where('profile_id', $profile->id)->orderBy('sort')->orderBy('id')->get();
        $items = PageItemRecord::query()->whereIn('page_id', $pages->pluck('id')->all() ?: [0])->orderBy('position')->get()->groupBy('page_id');
        /** @var list<int> $productIds */
        $productIds = array_values(array_map(intval(...), $items->flatten()->pluck('product_id')->unique()->all()));
        $products = ProductRecord::query()->whereIn('id', $productIds ?: [0])->get()->keyBy('id');
        $modifiers = $this->modifiers($productIds);
        $components = $this->components($productIds);

        return [
            'profile' => [
                'id' => $profile->ulid,
                'slug' => $profile->slug,
                'name' => $profile->name,
                'theme_color' => $profile->theme_color,
                'has_logo' => $profile->logo_key !== null,
                'tax_mode' => $profile->tax_mode,
                'vat_ppm' => (int) $profile->vat_ppm,
                'payment_methods' => array_values($profile->payment_methods),
                'receipt_header' => $profile->receipt_header,
                'receipt_footer' => $profile->receipt_footer,
                'attribute_schema' => array_values($profile->attribute_schema),
            ],
            'discount_types' => DB::table('cat_profile_discount_types as l')->join('cat_discount_types as d', 'd.id', '=', 'l.discount_type_id')
                ->where('l.profile_id', $profile->id)->orderBy('d.code')
                ->get(['d.ulid', 'd.code', 'd.name', 'd.kind', 'd.rate_ppm', 'd.requires_reference', 'd.active'])
                ->map(fn ($d) => [
                    'id' => (string) $d->ulid, 'code' => (string) $d->code, 'name' => (string) $d->name, 'kind' => (string) $d->kind,
                    'rate_ppm' => (int) $d->rate_ppm, 'requires_reference' => (bool) $d->requires_reference, 'active' => (bool) $d->active,
                ])->values()->all(),
            'pages' => $pages->map(fn (PageRecord $page) => [
                'id' => $page->ulid,
                'name' => $page->name,
                'icon' => $page->icon,
                'layout' => [
                    'columns' => (int) $page->layout['columns'], 'tile_size' => (string) $page->layout['tile_size'],
                    'show_images' => (bool) $page->layout['show_images'], 'show_prices' => (bool) $page->layout['show_prices'],
                ],
                'items' => ($items[$page->id] ?? collect())->values()->map(function (PageItemRecord $item) use ($products, $modifiers, $components): array {
                    /** @var ProductRecord $product */
                    $product = $products[$item->product_id];
                    $override = $item->price_override_centavos === null ? null : (int) $item->price_override_centavos;
                    $attributes = $item->getAttribute('attributes');

                    return [
                        'position' => (int) $item->position,
                        'product_id' => $product->ulid,
                        'type' => $product->type,
                        'sku' => $product->sku,
                        'barcode' => $product->barcode,
                        'name' => $product->name,
                        'description' => $product->description,
                        'has_image' => $product->image_key !== null,
                        'active' => (bool) $product->active,
                        'base_price_centavos' => (int) $product->base_price_centavos,
                        'price_override_centavos' => $override,
                        'price_centavos' => $override ?? (int) $product->base_price_centavos,
                        'bundle_discount_ppm' => $product->bundle_discount_ppm === null ? null : (int) $product->bundle_discount_ppm,
                        'discount_eligible' => (bool) $product->discount_eligible,
                        'tile_color' => $item->tile_color,
                        'attributes' => is_array($attributes) && $attributes !== [] ? $attributes : null,
                        'modifier_groups' => $modifiers[$product->id] ?? [],
                        'components' => $components[$product->id] ?? [],
                    ];
                })->all(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function modifiers(array $productIds): array
    {
        $groups = DB::table('cat_modifier_groups')->whereIn('product_id', $productIds ?: [0])->orderBy('sort')->orderBy('id')->get();
        $options = DB::table('cat_modifier_options')->whereIn('group_id', $groups->pluck('id')->all() ?: [0])->where('active', true)
            ->orderBy('sort')->orderBy('id')->get()->groupBy('group_id');
        $result = [];
        foreach ($groups as $group) {
            $result[(int) $group->product_id][] = [
                'id' => (string) $group->ulid, 'name' => (string) $group->name,
                'min_select' => (int) $group->min_select, 'max_select' => (int) $group->max_select,
                'options' => ($options[$group->id] ?? collect())->map(fn ($o) => [
                    'id' => (string) $o->ulid, 'name' => (string) $o->name, 'price_delta_centavos' => (int) $o->price_delta_centavos,
                ])->values()->all(),
            ];
        }

        return $result;
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function components(array $productIds): array
    {
        $result = [];
        $rows = DB::table('cat_bundle_components as c')->join('cat_products as p', 'p.id', '=', 'c.product_id')
            ->whereIn('c.bundle_id', $productIds ?: [0])->orderBy('p.name')->orderBy('p.id')
            ->get(['c.bundle_id', 'p.ulid', 'p.sku', 'p.name', 'c.qty', 'p.active']);
        foreach ($rows as $row) {
            $result[(int) $row->bundle_id][] = [
                'product_id' => (string) $row->ulid, 'sku' => (string) $row->sku, 'name' => (string) $row->name,
                'qty' => (int) $row->qty, 'active' => (bool) $row->active,
            ];
        }

        return $result;
    }
}
