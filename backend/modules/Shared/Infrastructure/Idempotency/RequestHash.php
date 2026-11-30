<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Idempotency;

/**
 * Fingerprint of an idempotent request: sha256(METHOD "\n" path "\n" canonical JSON body), where canonical JSON
 * sorts object keys recursively (list order is kept). An empty body counts as JSON `null`.
 */
final class RequestHash
{
    public static function compute(string $method, string $path, string $rawBody): string
    {
        $body = $rawBody === '' ? null : json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);

        return hash('sha256', strtoupper($method)."\n".$path."\n".self::canonicalJson($body));
    }

    public static function canonicalJson(mixed $value): string
    {
        return json_encode(
            self::sortKeys($value),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
        );
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $sorted = array_map(self::sortKeys(...), $value);
        if (! array_is_list($sorted)) {
            ksort($sorted, SORT_STRING);
        }

        return $sorted;
    }
}
