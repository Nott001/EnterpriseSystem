<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Illuminate\Support\Facades\DB;

/**
 * Pictures in published snapshots follow the product as it is now. A snapshot freezes `has_image` when it is
 * published, but the image endpoint always serves the product's current picture, so a picture added (or removed)
 * after publishing would stay hidden (or broken) until the next publish. Prices and names stay as published.
 */
final class PublishedImages
{
    /**
     * @param  list<array<string, mixed>>  $snapshots
     * @return array{0: list<array<string, mixed>>, 1: list<string>} The snapshots with live `has_image`, and the
     *                                                               sorted ULIDs of their products that have a picture (for ETags).
     */
    public static function overlay(array $snapshots): array
    {
        $ulids = [];
        foreach ($snapshots as $snapshot) {
            foreach ((array) ($snapshot['pages'] ?? []) as $page) {
                foreach ((array) ($page['items'] ?? []) as $item) {
                    if (isset($item['product_id'])) {
                        $ulids[(string) $item['product_id']] = true;
                    }
                }
            }
        }
        if ($ulids === []) {
            return [$snapshots, []];
        }
        /** @var list<string> $withImage */
        $withImage = DB::table('cat_products')->whereIn('ulid', array_keys($ulids))->whereNotNull('image_key')
            ->orderBy('ulid')->pluck('ulid')->map(strval(...))->all();
        $has = array_flip($withImage);

        foreach ($snapshots as $s => $snapshot) {
            foreach ((array) ($snapshot['pages'] ?? []) as $p => $page) {
                foreach ((array) ($page['items'] ?? []) as $i => $item) {
                    if (isset($item['product_id'])) {
                        $snapshots[$s]['pages'][$p]['items'][$i]['has_image'] = isset($has[(string) $item['product_id']]);
                    }
                }
            }
        }

        return [$snapshots, $withImage];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public static function one(array $snapshot): array
    {
        return self::overlay([$snapshot])[0][0];
    }
}
