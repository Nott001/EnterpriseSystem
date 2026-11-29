<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Modules\Audit\Domain\AuditChain;

/**
 * Walks aud_logs by id and checks every link (LOG-02): each row's prev_hash equals the previous
 * row's hash (genesis for the first), each stored hash matches the recomputed one, and the chain
 * head points at the last row.
 */
final class VerifyAuditChain
{
    public function __construct(
        private readonly AuditLogStore $store,
        private readonly int $batchSize = 1000,
    ) {}

    public function __invoke(): ChainVerification
    {
        return $this->store->inSnapshot($this->walk(...));
    }

    private function walk(): ChainVerification
    {
        $head = $this->store->head();
        $expectedPrev = AuditChain::GENESIS_HASH;
        $checked = 0;
        $lastId = 0;
        $lastUlid = null;

        do {
            $rows = $this->store->rowsAfter($lastId, $this->batchSize);
            foreach ($rows as $row) {
                $checked++;
                $id = (int) $row['id'];
                $ulid = (string) $row['ulid'];

                if ($row['prev_hash'] !== $expectedPrev) {
                    return new ChainVerification(false, $checked, $id, $ulid, ChainVerification::PREV_HASH_MISMATCH);
                }
                if (AuditChain::hash((string) $row['prev_hash'], $row) !== $row['hash']) {
                    return new ChainVerification(false, $checked, $id, $ulid, ChainVerification::HASH_MISMATCH);
                }

                $expectedPrev = (string) $row['hash'];
                $lastId = $id;
                $lastUlid = $ulid;
            }
        } while (count($rows) === $this->batchSize);

        if ($head->lastLogId !== $lastId || $head->lastHash !== $expectedPrev) {
            // A head ahead of the rows means trailing rows are missing; name the row the head expects.
            return $head->lastLogId > $lastId
                ? new ChainVerification(false, $checked, $head->lastLogId, null, ChainVerification::HEAD_MISMATCH)
                : new ChainVerification(false, $checked, $lastId, $lastUlid, ChainVerification::HEAD_MISMATCH);
        }

        return new ChainVerification(true, $checked);
    }
}
