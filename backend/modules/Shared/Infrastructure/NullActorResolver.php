<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure;

use Modules\Shared\Application\ActorResolver;

/** Nobody is signed in until spec 05 binds the session-backed resolver. */
final class NullActorResolver implements ActorResolver
{
    public function currentUserUlid(): ?string
    {
        return null;
    }

    public function currentRoles(): array
    {
        return [];
    }
}
