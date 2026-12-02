<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

use Modules\Shared\Application\Exceptions\Locked;

/**
 * Checks another user's credentials at a POS terminal, for a supervisor authorization (spec 09 §5, ADR 030 items
 * 3–4): username and password, plus a TOTP code when that user has MFA. Failures count toward the user's normal
 * AUTH-04 lockout and are audited; the signed-in session is not touched.
 */
interface SupervisorCredentials
{
    /**
     * @return VerifiedSupervisor|null Null when the username, password or code is wrong, or the account can't be used.
     *
     * @throws Locked When the account is locked.
     */
    public function verify(string $username, #[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $code, ?string $ip): ?VerifiedSupervisor;
}
