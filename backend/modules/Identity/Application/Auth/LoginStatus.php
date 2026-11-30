<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Modules\Identity\Infrastructure\Auth\SessionStage;

/** The `status` answered by POST /auth/login and /auth/mfa/verify (ADR 018). */
enum LoginStatus: string
{
    case MfaRequired = 'mfa_required';
    case PasswordChangeRequired = 'password_change_required';
    case MfaEnrollmentRequired = 'mfa_enrollment_required';
    case Ok = 'ok';

    public static function forStage(SessionStage $stage): self
    {
        return match ($stage) {
            SessionStage::PendingMfa => self::MfaRequired,
            SessionStage::PasswordChange => self::PasswordChangeRequired,
            SessionStage::MfaEnrollment => self::MfaEnrollmentRequired,
            SessionStage::Complete => self::Ok,
        };
    }
}
