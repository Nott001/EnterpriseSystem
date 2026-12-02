<?php

declare(strict_types=1);

namespace Modules\Sales\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

/** Part or all of a sale was refunded. Dispatched after the transaction commits. */
final readonly class RefundIssued extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $refundUlid,
        public string $saleUlid,
        public string $terminalUlid,
        public string $method,
        public int $amountCentavos,
        public string $authorizedBy,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'pos.refund_issued';
    }
}
