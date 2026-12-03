<?php

declare(strict_types=1);

namespace Modules\Audit\Infrastructure;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Modules\Audit\Application\AuditLogStore;
use Modules\Audit\Application\ChainHead;
use Modules\Audit\Domain\AuditChain;

/**
 * aud_logs / aud_chain_head on the application connection (app_rw: INSERT/SELECT on aud_logs,
 * UPDATE on aud_chain_head). Never updates or deletes audit rows.
 */
final class DatabaseAuditLogStore implements AuditLogStore
{
    private const HEAD_ID = 1;

    /** Deadlock retries when this store opened the transaction itself. */
    private const ATTEMPTS = 3;

    public function __construct(private readonly ConnectionResolverInterface $db) {}

    public function append(array $row): void
    {
        $connection = $this->connection();

        $connection->transaction(function () use ($connection, $row): void {
            // Serializes the chain: every writer waits here until the previous writer commits.
            $head = $connection->table('aud_chain_head')->where('id', self::HEAD_ID)->lockForUpdate()->first();
            if ($head === null) {
                throw new \RuntimeException('The audit chain head row is missing; run the migrations.');
            }

            $row['prev_hash'] = (string) $head->last_hash;
            $row['hash'] = AuditChain::hash($row['prev_hash'], $row);

            $id = $connection->table('aud_logs')->insertGetId(self::toColumns($row));

            $connection->table('aud_chain_head')->where('id', self::HEAD_ID)
                ->update(['last_log_id' => $id, 'last_hash' => $row['hash']]);
        }, self::ATTEMPTS);
    }

    public function inSnapshot(callable $work): mixed
    {
        // InnoDB REPEATABLE READ: the first read inside the transaction fixes the snapshot.
        return $this->connection()->transaction(fn () => $work());
    }

    public function head(): ChainHead
    {
        $head = $this->connection()->table('aud_chain_head')->where('id', self::HEAD_ID)->first();
        if ($head === null) {
            throw new \RuntimeException('The audit chain head row is missing; run the migrations.');
        }

        return new ChainHead((int) $head->last_log_id, (string) $head->last_hash);
    }

    public function rowsAfter(int $afterId, int $limit): array
    {
        $rows = $this->connection()->table('aud_logs')
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[] = self::fromColumns((array) $row);
        }

        return $result;
    }

    public function idRange(\DateTimeImmutable $from, \DateTimeImmutable $to): ?array
    {
        $row = $this->connection()->table('aud_logs')
            ->where('occurred_at', '>=', self::timestamp($from))
            ->where('occurred_at', '<', self::timestamp($to))
            ->selectRaw('MIN(id) AS first_id, MAX(id) AS last_id')
            ->first();

        return $row === null || $row->first_id === null ? null : [(int) $row->first_id, (int) $row->last_id];
    }

    public function hashBefore(int $id): ?string
    {
        $hash = $this->connection()->table('aud_logs')->where('id', '<', $id)->orderByDesc('id')->limit(1)->value('hash');

        return $hash === null ? null : (string) $hash;
    }

    public function rowsBetween(int $afterId, int $lastId, int $limit): array
    {
        $rows = $this->connection()->table('aud_logs')
            ->where('id', '>', $afterId)
            ->where('id', '<=', $lastId)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[] = self::fromColumns((array) $row);
        }

        return $result;
    }

    public function hasRowsAfter(int $id): bool
    {
        return $this->connection()->table('aud_logs')->where('id', '>', $id)->exists();
    }

    public function latestArchive(): ?array
    {
        $row = $this->connection()->table('aud_logs')
            ->where('action', 'audit.retention_archived')
            ->orderByDesc('id')
            ->first();

        if ($row === null) {
            return null;
        }

        /** @var array{before?: array<string, mixed>, after?: array<string, mixed>}|null $changes */
        $changes = $row->changes === null ? null : json_decode((string) $row->changes, true, 512, JSON_THROW_ON_ERROR);
        $after = $changes['after'] ?? null;
        if (! is_array($after) || ! isset($after['last_id'], $after['last_hash'])) {
            return null;
        }

        return ['last_id' => (int) $after['last_id'], 'last_hash' => (string) $after['last_hash']];
    }

    private static function timestamp(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private function connection(): ConnectionInterface
    {
        return $this->db->connection();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function toColumns(array $row): array
    {
        /** @var \DateTimeImmutable $occurredAt */
        $occurredAt = $row['occurred_at'];
        $row['occurred_at'] = self::timestamp($occurredAt);
        $row['changes'] = $row['changes'] === null
            ? null
            : json_encode($row['changes'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function fromColumns(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['occurred_at'] = new \DateTimeImmutable((string) $row['occurred_at'], new \DateTimeZone('UTC'));
        $row['changes'] = $row['changes'] === null
            ? null
            : json_decode((string) $row['changes'], true, 512, JSON_THROW_ON_ERROR);

        return $row;
    }
}
