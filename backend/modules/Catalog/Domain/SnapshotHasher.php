<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain;

/**
 * SHA-256 of a snapshot's canonical JSON (object keys sorted at every level; lists keep their order). Used for
 * cat_profile_versions.snapshot_hash and the "unpublished changes" check (ADR 029 item 10).
 */
final class SnapshotHasher
{
    /** @param array<mixed> $snapshot */
    public static function hash(array $snapshot): string
    {
        return hash('sha256', self::canonicalJson($snapshot));
    }

    /** @param array<mixed> $value */
    public static function canonicalJson(array $value): string
    {
        return json_encode(self::sorted($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);

            return (object) array_map(self::sorted(...), $value);
        }

        return array_map(self::sorted(...), $value);
    }
}
