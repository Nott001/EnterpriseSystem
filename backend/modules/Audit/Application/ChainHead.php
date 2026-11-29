<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

/** The aud_chain_head row: the id and hash of the last audit row. */
final readonly class ChainHead
{
    public function __construct(
        public int $lastLogId,
        public string $lastHash,
    ) {}
}
