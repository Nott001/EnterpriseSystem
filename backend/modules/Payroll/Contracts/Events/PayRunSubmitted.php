<?php

declare(strict_types=1);

namespace Modules\Payroll\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

/** Dispatched after the transaction commits (01 §2). Carries ids and totals only, never per-employee pay. */
final readonly class PayRunSubmitted extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $runUlid,
        public string $periodCode,
        public string $payrollGroup,
        public string $payDate,
        public int $headcount,
        public int $grossCentavos,
        public int $netCentavos,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'payroll.pay_run_submitted';
    }
}
