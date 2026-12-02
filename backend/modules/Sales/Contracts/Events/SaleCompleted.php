<?php

declare(strict_types=1);

namespace Modules\Sales\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

/** A sale was completed; Reporting (spec 11) projects it. Dispatched after the transaction commits. */
final readonly class SaleCompleted extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $saleUlid,
        public string $receiptNo,
        public string $terminalUlid,
        public string $shiftUlid,
        public string $cashierUserUlid,
        public string $profileUlid,
        public int $amountDueCentavos,
        public string $completedAt,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'pos.sale_completed';
    }
}
