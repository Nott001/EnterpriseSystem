<?php

declare(strict_types=1);

namespace Modules\Audit\Tests\Support;

use Modules\Audit\Application\AuditLogStore;
use Modules\Audit\Application\ChainHead;
use Modules\Audit\Domain\AuditChain;

/** Test double: the chain kept in memory, linked exactly like the database store. */
final class InMemoryAuditLogStore implements AuditLogStore
{
    /** @var array<int, array<string, mixed>> */
    public array $rows = [];

    public ChainHead $head;

    public function __construct()
    {
        $this->head = new ChainHead(0, AuditChain::GENESIS_HASH);
    }

    public function append(array $row): void
    {
        $id = $this->head->lastLogId + 1;
        $row['prev_hash'] = $this->head->lastHash;
        $row['hash'] = AuditChain::hash($row['prev_hash'], $row);
        $this->rows[$id] = ['id' => $id, ...$row];
        $this->head = new ChainHead($id, $row['hash']);
    }

    public function inSnapshot(callable $work): mixed
    {
        return $work();
    }

    public function head(): ChainHead
    {
        return $this->head;
    }

    public function rowsAfter(int $afterId, int $limit): array
    {
        ksort($this->rows);
        $rows = array_values(array_filter($this->rows, fn (array $r): bool => $r['id'] > $afterId));

        return array_slice($rows, 0, $limit);
    }

    public function idRange(\DateTimeImmutable $from, \DateTimeImmutable $to): ?array
    {
        $ids = array_keys(array_filter($this->rows, fn (array $r): bool => $r['occurred_at'] >= $from && $r['occurred_at'] < $to));

        return $ids === [] ? null : [min($ids), max($ids)];
    }

    public function hashBefore(int $id): ?string
    {
        $before = array_filter($this->rows, fn (array $r): bool => $r['id'] < $id);

        return $before === [] ? null : (string) $before[max(array_keys($before))]['hash'];
    }

    public function rowsBetween(int $afterId, int $lastId, int $limit): array
    {
        return array_values(array_filter($this->rowsAfter($afterId, $limit), fn (array $r): bool => $r['id'] <= $lastId));
    }

    public function hasRowsAfter(int $id): bool
    {
        return array_filter($this->rows, fn (array $r): bool => $r['id'] > $id) !== [];
    }

    public function latestArchive(): ?array
    {
        return null;
    }
}
