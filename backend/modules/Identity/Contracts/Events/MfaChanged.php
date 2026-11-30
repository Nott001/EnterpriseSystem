<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts\Events;

use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;

final readonly class MfaChanged extends DomainEvent
{
    public function __construct(
        Ulid $eventId,
        \DateTimeImmutable $occurredAt,
        public string $userUlid,
        /** enrolled | disabled | reset | recovery_codes_regenerated */
        public string $change,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public function name(): string
    {
        return 'identity.mfa_changed';
    }
}
