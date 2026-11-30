<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

/** One audit row as shown to the person it concerns. No changes, reasons or other people's details. */
final readonly class AuditEntry
{
    public function __construct(
        public string $action,
        public string $outcome,
        public \DateTimeImmutable $occurredAt,
        public ?string $ip,
    ) {}
}
