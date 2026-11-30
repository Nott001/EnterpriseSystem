<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

interface AccountSecurity
{
    /** Null when the user does not exist. "Previous login" is the sign-in before the newest one. */
    public function summary(string $userUlid): ?AccountSecuritySummary;

    /** @return list<string> Role codes whose MFA requirement is seeded and cannot be switched off (AUTH-05). */
    public function lockedMfaRoles(): array;
}
