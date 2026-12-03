<?php

declare(strict_types=1);

namespace Modules\Reporting\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

/** A queued export's file is ready to download (spec 11 §4, ADR 035 item 16). */
final readonly class ExportReady extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $exportUlid,
        public string $userUlid,
        public string $report,
        public int $rowCount,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'reporting.export_ready';
    }
}
