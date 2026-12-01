<?php

declare(strict_types=1);

namespace Modules\Catalog\Http;

use Illuminate\Http\JsonResponse;

/** JSON helpers shared by the Catalog controllers (02 §3). */
trait Responds
{
    /** @param array<string, mixed> $item */
    private static function one(array $item, int $status = 200, ?string $location = null): JsonResponse
    {
        $headers = ['Cache-Control' => 'no-store, private'];
        $meta = [];
        if (isset($item['etag']) && is_string($item['etag'])) {
            $headers['ETag'] = $item['etag'];
            $meta['etag'] = $item['etag'];
        }
        if ($location !== null) {
            $headers['Location'] = $location;
        }

        return new JsonResponse(['data' => $item] + ($meta === [] ? [] : ['meta' => $meta]), $status, $headers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $meta
     */
    private static function many(array $items, array $meta = []): JsonResponse
    {
        return new JsonResponse(['data' => array_values($items)] + ($meta === [] ? [] : ['meta' => $meta]), 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
