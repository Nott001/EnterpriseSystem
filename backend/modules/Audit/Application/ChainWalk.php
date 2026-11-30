<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Modules\Audit\Domain\AuditChain;

/**
 * Checks consecutive rows of the chain (LOG-02): each row's prev_hash equals the hash before it and each stored hash
 * matches the recomputed one. Shared by the full walk (audit:verify) and the range walk (the viewer's verify).
 */
final class ChainWalk
{
    public int $checked = 0;

    public int $lastId;

    public ?string $lastUlid = null;

    public ?ChainVerification $failure = null;

    private function __construct(public string $expectedPrev, int $afterId)
    {
        $this->lastId = $afterId;
    }

    /**
     * @param  callable(int $afterId, int $limit): list<array<string, mixed>>  $fetch  Rows after an id, in id order.
     */
    public static function run(callable $fetch, string $expectedPrev, int $afterId, int $batchSize): self
    {
        $walk = new self($expectedPrev, $afterId);

        do {
            $rows = $fetch($walk->lastId, $batchSize);
            foreach ($rows as $row) {
                $walk->checked++;
                $id = (int) $row['id'];
                $ulid = (string) $row['ulid'];

                if ($row['prev_hash'] !== $walk->expectedPrev) {
                    $walk->failure = new ChainVerification(false, $walk->checked, $id, $ulid, ChainVerification::PREV_HASH_MISMATCH);

                    return $walk;
                }
                if (AuditChain::hash((string) $row['prev_hash'], $row) !== $row['hash']) {
                    $walk->failure = new ChainVerification(false, $walk->checked, $id, $ulid, ChainVerification::HASH_MISMATCH);

                    return $walk;
                }

                $walk->expectedPrev = (string) $row['hash'];
                $walk->lastId = $id;
                $walk->lastUlid = $ulid;
            }
        } while (count($rows) === $batchSize);

        return $walk;
    }

    /** Compares the walk's end with the chain head; null when they agree. */
    public function headMismatch(ChainHead $head): ?ChainVerification
    {
        if ($head->lastLogId === $this->lastId && $head->lastHash === $this->expectedPrev) {
            return null;
        }

        // A head ahead of the rows means trailing rows are missing; name the row the head expects.
        return $head->lastLogId > $this->lastId
            ? new ChainVerification(false, $this->checked, $head->lastLogId, null, ChainVerification::HEAD_MISMATCH)
            : new ChainVerification(false, $this->checked, $this->lastId, $this->lastUlid, ChainVerification::HEAD_MISMATCH);
    }
}
