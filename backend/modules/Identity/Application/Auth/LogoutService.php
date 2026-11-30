<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Contracts\Session\Session;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\ModuleServiceProvider;

/** POST /auth/logout: audit, sign out, delete the session row (SESS-02, SESS-04). */
final readonly class LogoutService
{
    public function __construct(private CurrentUser $current, private AuditLogger $audit, private AuthSession $authSession) {}

    public function logout(Session $session): void
    {
        $identity = $this->current->identity();
        if ($identity !== null) {
            $this->audit->record('auth.logout', new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $identity->ulid));
        }
        $this->authSession->end($session);
    }
}
