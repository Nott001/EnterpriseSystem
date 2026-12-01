<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

/**
 * One audit row about a subject, for a history timeline (spec 07 employee timeline). The changes are as stored:
 * PI and SPI values were already replaced by [REDACTED] when the row was written.
 */
final readonly class SubjectHistoryEntry
{
    /** @param array<string, mixed>|null $changes */
    public function __construct(
        public string $action,
        public string $outcome,
        public \DateTimeImmutable $occurredAt,
        public ?string $actorUlid,
        public ?string $actorName,
        public ?array $changes,
        public ?string $reason,
    ) {}
}
