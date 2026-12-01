<?php

declare(strict_types=1);

namespace Modules\Sales\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

/** A completed sale was voided in its shift. Dispatched after the transaction commits. */
final readonly class SaleVoided extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $saleUlid,
        public string $receiptNo,
        public string $terminalUlid,
        public int $amountDueCentavos,
        public string $authorizedBy,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'pos.sale_voided';
    }
}
