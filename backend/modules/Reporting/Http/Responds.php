<?php

declare(strict_types=1);

namespace Modules\Reporting\Http;

use Illuminate\Http\JsonResponse;
use Modules\Reporting\Application\Reports\ReportQuery;

/** JSON helpers for Reporting controllers (02 §3); every report list carries meta.totals over the whole filtered set. */
trait Responds
{
    /**
     * @param  array{rows: list<array<string, mixed>>, total: int, totals: array<string, int>}  $result
     * @param  array<string, mixed>  $extraMeta
     */
    private static function report(array $result, ReportQuery $query, array $extraMeta = []): JsonResponse
    {
        return self::json(['data' => array_values($result['rows']), 'meta' => $query->meta($result['total'], $result['totals']) + $extraMeta]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    private static function json(array $body, int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse($body, $status, ['Cache-Control' => 'no-store, private'] + $headers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
