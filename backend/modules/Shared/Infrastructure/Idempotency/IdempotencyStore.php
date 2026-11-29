<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Idempotency;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Shared\Domain\Clock;

/**
 * `sys_idempotency_keys` (02 §5). A key is claimed by inserting an in-progress row (status 0); the unique
 * (user_ulid, idem_key) index makes the claim atomic, so of two concurrent requests exactly one wins.
 * Rows older than 24 hours count as absent and are purged daily.
 */
final class IdempotencyStore
{
    public const IN_PROGRESS = 0;

    public const TTL_HOURS = 24;

    private const TABLE = 'sys_idempotency_keys';

    private const TIMESTAMP = 'Y-m-d H:i:s.u';

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
    ) {}

    /**
     * Claims the key for this request. Returns null when the caller now owns the key and must run the
     * handler, or the existing record when the key is already taken. Call it outside any transaction so
     * the claim commits on its own.
     */
    public function claim(string $userUlid, string $key, string $method, string $path, string $requestHash): ?IdempotencyRecord
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $this->db->table(self::TABLE)->insert([
                    'idem_key' => $key,
                    'user_ulid' => $userUlid,
                    'method' => $method,
                    'path' => $path,
                    'request_hash' => $requestHash,
                    'response_status' => self::IN_PROGRESS,
                    'response_body' => 'null',
                    'created_at' => $this->clock->now()->format(self::TIMESTAMP),
                ]);

                return null;
            } catch (UniqueConstraintViolationException) {
                // Taken: read it below.
            }

            $row = $this->db->table(self::TABLE)
                ->where('user_ulid', $userUlid)
                ->where('idem_key', $key)
                ->first(['id', 'request_hash', 'response_status', 'response_body', 'created_at']);

            if ($row === null) {
                continue; // Released or purged in between: try to claim again.
            }

            if ((string) $row->created_at < $this->cutoff()) {
                $this->db->table(self::TABLE)->where('id', $row->id)->where('created_at', $row->created_at)->delete();

                continue; // Expired: treat as absent.
            }

            return new IdempotencyRecord((string) $row->request_hash, (int) $row->response_status, (string) $row->response_body);
        }

        throw new \RuntimeException('Could not claim the idempotency key.');
    }

    public function complete(string $userUlid, string $key, int $status, string $jsonBody): void
    {
        $this->db->table(self::TABLE)
            ->where('user_ulid', $userUlid)
            ->where('idem_key', $key)
            ->update(['response_status' => $status, 'response_body' => $jsonBody]);
    }

    public function release(string $userUlid, string $key): void
    {
        $this->db->table(self::TABLE)->where('user_ulid', $userUlid)->where('idem_key', $key)->delete();
    }

    /** Deletes rows past the 24-hour window; returns how many were deleted. */
    public function purgeExpired(): int
    {
        return $this->db->table(self::TABLE)->where('created_at', '<', $this->cutoff())->delete();
    }

    private function cutoff(): string
    {
        return $this->clock->now()->modify('-'.self::TTL_HOURS.' hours')->format(self::TIMESTAMP);
    }
}
