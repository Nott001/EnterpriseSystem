<?php

declare(strict_types=1);

namespace Modules\Sales\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

/** A shift was closed with its Z-reading. Dispatched after the transaction commits. */
final readonly class ShiftClosed extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $shiftUlid,
        public string $terminalUlid,
        public string $cashierUserUlid,
        public int $expectedCashCentavos,
        public int $countedCashCentavos,
        public int $varianceCentavos,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'pos.shift_closed';
    }
}
