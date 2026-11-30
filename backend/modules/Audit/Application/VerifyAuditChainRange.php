<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Modules\Audit\Domain\AuditChain;

/**
 * Checks the part of the chain whose rows occurred in [from, to): every row from the first to the last such id,
 * in id order. The first row must link to the row just before it (or to genesis when there is none), and when the
 * range reaches the newest row, the chain head must point at it.
 */
final class VerifyAuditChainRange
{
    public function __construct(
        private readonly AuditLogStore $store,
        private readonly int $batchSize = 1000,
    ) {}

    public function __invoke(\DateTimeImmutable $from, \DateTimeImmutable $to): ChainVerification
    {
        return $this->store->inSnapshot(fn (): ChainVerification => $this->walk($from, $to));
    }

    private function walk(\DateTimeImmutable $from, \DateTimeImmutable $to): ChainVerification
    {
        $head = $this->store->head();
        $range = $this->store->idRange($from, $to);
        if ($range === null) {
            return new ChainVerification(true, 0);
        }
        [$firstId, $lastId] = $range;

        $walk = ChainWalk::run(
            fn (int $afterId, int $limit): array => $this->store->rowsBetween($afterId, $lastId, $limit),
            $this->store->hashBefore($firstId) ?? AuditChain::GENESIS_HASH,
            $firstId - 1,
            $this->batchSize,
        );
        if ($walk->failure !== null) {
            return $walk->failure;
        }
        if (! $this->store->hasRowsAfter($lastId) && ($mismatch = $walk->headMismatch($head)) !== null) {
            return $mismatch;
        }

        return new ChainVerification(true, $walk->checked);
    }
}
