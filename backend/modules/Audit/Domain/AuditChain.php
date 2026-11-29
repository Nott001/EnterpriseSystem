<?php

declare(strict_types=1);

namespace Modules\Audit\Domain;

/**
 * The tamper-evident hash chain (LOG-02): hash = sha256(prev_hash . canonical_json(row)), where the
 * hashed row is every aud_logs column except id and hash.
 */
final class AuditChain
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /** Columns that are not part of the hashed row. */
    private const EXCLUDED = ['id', 'hash'];

    /**
     * Keys sorted recursively (lists keep their order); timestamps as Y-m-d\TH:i:s.u\Z in UTC.
     *
     * @param  array<array-key, mixed>  $row
     */
    public static function canonicalJson(array $row): string
    {
        return json_encode(self::normalise($row), self::JSON_FLAGS);
    }

    /** @param  array<string, mixed>  $row */
    public static function hash(string $prevHash, array $row): string
    {
        foreach (self::EXCLUDED as $column) {
            unset($row[$column]);
        }

        return hash('sha256', $prevHash.self::canonicalJson($row));
    }

    private static function normalise(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.u\Z');
        }

        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value, SORT_STRING);
            }

            return array_map(self::normalise(...), $value);
        }

        if ($value === null || is_scalar($value)) {
            return $value;
        }

        throw new \InvalidArgumentException('Audit rows may contain only scalars, arrays, null and timestamps.');
    }
}
