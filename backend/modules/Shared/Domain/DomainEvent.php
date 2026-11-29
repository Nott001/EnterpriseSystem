<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

/** Something that happened in a module. Published through the EventBus. */
abstract readonly class DomainEvent
{
    public function __construct(
        public Ulid $eventId,
        public \DateTimeImmutable $occurredAt,
    ) {}

    /** Stable event name, e.g. "employee.registered". */
    abstract public function name(): string;
}
