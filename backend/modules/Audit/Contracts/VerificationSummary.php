<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

/** The outcome of the latest audit chain verification (LOG-02), as recorded by its audit.verified row. */
final readonly class VerificationSummary
{
    public function __construct(
        public \DateTimeImmutable $at,
        public bool $valid,
        public int $checked,
    ) {}
}
