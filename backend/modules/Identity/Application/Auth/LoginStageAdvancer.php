<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Contracts\Session\Session;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Identity\Infrastructure\Persistence\UserRecord;

/**
 * For My Account (Task 5): after a forced password change or an MFA confirmation, moves the current session
 * to the next ADR 018 stage computed from the database, and regenerates the session ID (SESS-02).
 * Call it after the change has committed.
 */
final readonly class LoginStageAdvancer
{
    public function __construct(private SignInCompleter $completer, private AuthSession $authSession) {}

    public function advance(UserRecord $user, ?Session $session = null): SessionStage
    {
        $session ??= app('session.store');
        $fresh = $user->fresh() ?? $user;
        $stage = $this->completer->nextStage($fresh);
        $this->authSession->setStage($session, $stage);

        return $stage;
    }
}
