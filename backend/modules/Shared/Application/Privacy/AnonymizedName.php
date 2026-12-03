<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

use RuntimeException;

/**
 * The stable replacement for a person's name: ANONYMIZED-{first 8 hex of HMAC-SHA256(ULID)}.
 * Using BLIND_INDEX_KEY makes the same person get the same value in every module.
 */
final class AnonymizedName
{
    public static function for(string $ulid): string
    {
        return 'ANONYMIZED-'.substr(hash_hmac('sha256', $ulid, self::key()), 0, 8);
    }

    private static function key(): string
    {
        $key = $_ENV['BLIND_INDEX_KEY'] ?? $_SERVER['BLIND_INDEX_KEY'] ?? null;

        if (! is_string($key) || strlen($key) < 32) {
            $configured = function_exists('config') ? config('security.blind_index_key') : null;
            $key = is_string($configured) ? $configured : null;
        }

        if (! is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('BLIND_INDEX_KEY is missing or shorter than 32 bytes.');
        }

        return $key;
    }
}
