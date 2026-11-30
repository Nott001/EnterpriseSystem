<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

interface CurrentUser
{
    /** Null when nobody is signed in or the sign-in is still waiting for the MFA code. */
    public function identity(): ?UserIdentity;

    public function can(string $permission): bool;
}
