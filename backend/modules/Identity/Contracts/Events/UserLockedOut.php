<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

final readonly class UserLockedOut extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $userUlid,
        public \DateTimeImmutable $lockedUntil,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'identity.user_locked_out';
    }
}
