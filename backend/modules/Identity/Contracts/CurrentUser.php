<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

interface CurrentUser
{
    /** Null when nobody is signed in or the sign-in is still waiting for the MFA code. */
    public function identity(): ?UserIdentity;

    public function can(string $permission): bool;

    /** True when a user is signed in and owes no sign-in step (no password change or MFA enrolment pending). */
    public function isFullySignedIn(): bool;
}
