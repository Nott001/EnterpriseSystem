<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

/** Persistence port for the audit chain (implemented in Infrastructure). */
interface AuditLogStore
{
    /**
     * Appends one row: locks the chain head FOR UPDATE, sets prev_hash to the head's hash, computes
     * the row hash, inserts and moves the head, all in one transaction (the caller's, if one is open).
     *
     * @param  array<string, mixed>  $row  Every aud_logs column except id, prev_hash and hash;
     *                                     occurred_at as a DateTimeImmutable, changes as an array or null.
     */
    public function append(array $row): void;

    /**
     * Runs the callback against one consistent snapshot, so the head and rows read inside it agree
     * even while other connections keep appending.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function inSnapshot(callable $work): mixed;

    public function head(): ChainHead;

    /**
     * Rows with id > $afterId in id order, in the same shape append() hashes, plus id and hash.
     *
     * @return list<array<string, mixed>>
     */
    public function rowsAfter(int $afterId, int $limit): array;

    /**
     * The lowest and highest row id with occurred_at in [from, to), or null when no row is in the range.
     *
     * @return array{0: int, 1: int}|null
     */
    public function idRange(\DateTimeImmutable $from, \DateTimeImmutable $to): ?array;

    /** The hash of the row with the greatest id below $id, or null when there is none. */
    public function hashBefore(int $id): ?string;

    /**
     * Rows with $afterId < id <= $lastId in id order, shaped like rowsAfter().
     *
     * @return list<array<string, mixed>>
     */
    public function rowsBetween(int $afterId, int $lastId, int $limit): array;

    public function hasRowsAfter(int $id): bool;

    /**
     * The last archived prefix recorded by an audit.retention_archived entry: its last log id and last hash.
     *
     * @return array{last_id: int, last_hash: string}|null
     */
    public function latestArchive(): ?array;
}
