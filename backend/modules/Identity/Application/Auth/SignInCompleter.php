<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Contracts\Session\Session;
use Modules\Identity\Application\Roles\MfaRequirement;
use Modules\Identity\Contracts\Events\UserLoggedIn;
use Modules\Identity\Domain\Roles\SuperAdminRules;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Signs the user into the guard once the password (and MFA, when enrolled) is proven, in the first ADR 018
 * stage that applies. Records the login time and alerts on every Super Admin sign-in (LOG-05).
 */
final readonly class SignInCompleter
{
    public function __construct(
        private AuthSession $authSession,
        private RoleRepository $roles,
        private MfaRepository $mfa,
        private UserRepository $users,
        private TransactionManager $tx,
        private EventBus $events,
        private UlidGenerator $ulids,
        private Clock $clock,
        private SecurityAlerts $alerts,
        private MfaRequirement $mfaRequirement,
    ) {}

    /** The ADR 018 stage for a user whose identity (password and any enrolled MFA) is proven. */
    public function nextStage(UserRecord $user): SessionStage
    {
        if ($user->must_change_password) {
            return SessionStage::PasswordChange;
        }
        $mfaRequired = $this->mfaRequirement->requiresMfa($this->roles->rolesOf($user->id));
        if ($mfaRequired && ! $this->mfa->isConfirmed($user->id)) {
            return SessionStage::MfaEnrollment;
        }

        return SessionStage::Complete;
    }

    public function complete(Session $session, UserRecord $user): SessionStage
    {
        $stage = $this->nextStage($user);
        $this->tx->run(function () use ($user): void {
            $now = $this->clock->now();
            $user->last_login_at = $now;
            $this->users->save($user);
            $this->events->publish(new UserLoggedIn($this->ulids->generate(), $now, $user->ulid));
            $isSuperAdmin = array_filter($this->roles->rolesOf($user->id), fn ($r) => $r->code === SuperAdminRules::ROLE) !== [];
            if ($isSuperAdmin) {
                $this->alerts->raise(SecurityAlerts::SUPER_ADMIN_LOGIN, $user->ulid);
            }
        });
        $this->authSession->signIn($session, $user, $stage);

        return $stage;
    }
}
