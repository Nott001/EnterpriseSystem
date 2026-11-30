<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

final readonly class RolesChanged extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $userUlid,
        /** @var list<string> */
        public array $before,
        /** @var list<string> */
        public array $after,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'identity.roles_changed';
    }
}
