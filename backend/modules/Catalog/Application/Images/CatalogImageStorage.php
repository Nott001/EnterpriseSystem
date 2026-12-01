<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Images;

/** Private object storage for product images and profile logos (VAL-05, ADR 029 item 9). */
interface CatalogImageStorage
{
    /**
     * Stores the renditions under one new random key and returns it.
     *
     * @param  array<int, string>  $renditions  size in px => WebP bytes
     */
    public function put(array $renditions): string;

    public function get(string $key, int $size): ?string;

    /** @param list<int> $sizes */
    public function delete(string $key, array $sizes): void;
}
