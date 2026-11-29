<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

/** Result of walking the audit chain. */
final readonly class ChainVerification
{
    public const HASH_MISMATCH = 'HASH_MISMATCH';

    public const PREV_HASH_MISMATCH = 'PREV_HASH_MISMATCH';

    public const HEAD_MISMATCH = 'HEAD_MISMATCH';

    public function __construct(
        public bool $ok,
        public int $rowsChecked,
        public ?int $brokenAtId = null,
        public ?string $brokenAtUlid = null,
        public ?string $reason = null,
    ) {}
}
