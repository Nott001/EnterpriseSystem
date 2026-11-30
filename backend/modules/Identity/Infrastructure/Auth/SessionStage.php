<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Auth;

/** Where a sign-in stands (ADR 018). Stored in the session under SessionKeys::STAGE. */
enum SessionStage: string
{
    /** Password accepted; waiting for the TOTP or recovery code. The guard has no user yet. */
    case PendingMfa = 'pending_mfa';

    /** Signed in, but must change the password before anything else. */
    case PasswordChange = 'password_change';

    /** Signed in, but a role requires MFA and none is enrolled. */
    case MfaEnrollment = 'mfa_enrollment';

    case Complete = 'complete';
}
