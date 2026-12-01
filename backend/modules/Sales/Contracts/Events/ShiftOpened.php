<?php

declare(strict_types=1);

namespace Modules\Sales\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

/** A cashier opened a shift on a terminal (spec 09 §7). Dispatched after the transaction commits. */
final readonly class ShiftOpened extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $shiftUlid,
        public string $terminalUlid,
        public string $cashierUserUlid,
        public int $openingFloatCentavos,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'pos.shift_opened';
    }
}
