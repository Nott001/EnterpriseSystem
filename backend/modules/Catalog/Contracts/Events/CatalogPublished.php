<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

/** A profile version was published (01 §2). Dispatched after the transaction commits. */
final readonly class CatalogPublished extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $profileUlid,
        public int $version,
        public string $snapshotHash,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'catalog.published';
    }
}
