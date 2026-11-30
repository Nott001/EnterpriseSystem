<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Users;

use Modules\Identity\Infrastructure\Persistence\UserRecord;

/**
 * Placeholder binding until the reset mail sender is wired in. Fails loudly rather than pretending a link
 * was sent.
 */
final class UnwiredPasswordResetLink implements SendsPasswordResetLink
{
    public function send(UserRecord $user): void
    {
        throw new \LogicException('No password reset link sender is bound to SendsPasswordResetLink.');
    }
}
