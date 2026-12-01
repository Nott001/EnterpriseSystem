<?php

declare(strict_types=1);

namespace Modules\Employees\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

/** Dispatched after the transaction commits (01 §2). */
final readonly class EmployeeRegistered extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $employeeUlid,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'employees.employee_registered';
    }
}
