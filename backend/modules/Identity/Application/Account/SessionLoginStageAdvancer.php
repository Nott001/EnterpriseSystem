<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Account;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Session\Session;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;

/** Default AdvancesLoginStage: recomputes the ADR 018 step for a restricted session. */
final readonly class SessionLoginStageAdvancer implements AdvancesLoginStage
{
    public function __construct(
        private Container $container,
        private RoleRepository $roles,
        private MfaRepository $mfa,
    ) {}

    public function advance(UserRecord $user): void
    {
        /** @var Session $session */
        $session = $this->container->make('session.store');
        $stage = SessionStage::tryFrom((string) $session->get(SessionKeys::STAGE));
        if ($stage !== SessionStage::PasswordChange && $stage !== SessionStage::MfaEnrollment) {
            return;
        }

        $session->put(SessionKeys::STAGE, $this->nextStage($user)->value);
    }

    private function nextStage(UserRecord $user): SessionStage
    {
        if ($user->must_change_password) {
            return SessionStage::PasswordChange;
        }
        $needsMfa = array_filter($this->roles->rolesOf($user->id), fn ($r) => $r->requiresMfa) !== [];
        if ($needsMfa && ! $this->mfa->isConfirmed($user->id)) {
            return SessionStage::MfaEnrollment;
        }

        return SessionStage::Complete;
    }
}
