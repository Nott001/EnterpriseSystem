<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Modules\Audit\Domain\AuditChain;

/** Verifies one contiguous id range of the chain before it is archived (ADR 037 item 18). */
final readonly class VerifyAuditChainIds
{
    public function __construct(
        private AuditLogStore $store,
        private int $batchSize = 1000,
    ) {}

    public function __invoke(int $firstId, int $lastId): ChainVerification
    {
        if ($firstId > $lastId) {
            return new ChainVerification(true, 0);
        }

        $expectedPrev = $this->store->hashBefore($firstId) ?? AuditChain::GENESIS_HASH;
        $walk = ChainWalk::run(
            fn (int $afterId, int $limit): array => $this->store->rowsBetween($afterId, $lastId, $limit),
            $expectedPrev,
            $firstId - 1,
            $this->batchSize,
        );

        if ($walk->failure !== null) {
            return $walk->failure;
        }

        return new ChainVerification(true, $walk->checked);
    }
}
