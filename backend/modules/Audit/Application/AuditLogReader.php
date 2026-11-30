<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

/** Read side of aud_logs for the viewer (implemented in Infrastructure). Every filter value is bound, never inlined. */
interface AuditLogReader
{
    public function count(AuditLogFilter $filter): int;

    /** @return list<AuditLogEntry> Ordered by occurred_at (then id) in the given direction. */
    public function page(AuditLogFilter $filter, bool $newestFirst, int $number, int $size): array;

    public function find(string $ulid): ?AuditLogEntry;

    /**
     * Calls $each with every matching row in id order, in chunks of $chunkSize (for the export).
     *
     * @param  callable(list<AuditLogEntry>): void  $each
     */
    public function chunk(AuditLogFilter $filter, int $chunkSize, callable $each): void;
}
