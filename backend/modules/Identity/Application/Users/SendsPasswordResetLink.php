<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Users;

use Modules\Identity\Infrastructure\Persistence\UserRecord;

/**
 * Issues a password reset token for the account and emails the link (AUTH-06). Implemented by the
 * authentication part of the module (PasswordResetMail); called only for accounts that have an email.
 */
interface SendsPasswordResetLink
{
    public function send(UserRecord $user): void;
}
