<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

/** Who is acting. Bound to the real session user in spec 05. */
interface ActorResolver
{
    public function currentUserUlid(): ?string;

    /**
     * @return list<string> Role codes, e.g. ['ADMIN'].
     */
    public function currentRoles(): array;
}
