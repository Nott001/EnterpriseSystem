<?php

declare(strict_types=1);

namespace Modules\Sales\Http;

use Illuminate\Http\JsonResponse;

/** JSON helpers shared by the Sales controllers (02 §3). POS data is never cached. */
trait Responds
{
    /** @param array<string, mixed>|null $item */
    private static function one(?array $item, int $status = 200, ?string $location = null): JsonResponse
    {
        $headers = ['Cache-Control' => 'no-store, private'];
        if ($location !== null) {
            $headers['Location'] = $location;
        }

        return new JsonResponse(['data' => $item], $status, $headers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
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
