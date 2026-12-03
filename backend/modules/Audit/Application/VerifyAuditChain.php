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
        $archive = $this->store->latestArchive();
        $walk = ChainWalk::run(
            $this->store->rowsAfter(...),
            $archive['last_hash'] ?? AuditChain::GENESIS_HASH,
            $archive['last_id'] ?? 0,
            $this->batchSize,
        );

        return $walk->failure ?? $walk->headMismatch($head) ?? new ChainVerification(true, $walk->checked);
    }
}
