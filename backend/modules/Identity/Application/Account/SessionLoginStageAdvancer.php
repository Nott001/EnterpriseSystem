<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Account;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Session\Session;
use Modules\Identity\Application\Auth\LoginStageAdvancer;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Identity\Infrastructure\Persistence\UserRecord;

/**
 * Moves a restricted sign-in (password change or MFA enrolment) to its next ADR 018 step, using the
 * authentication backend's LoginStageAdvancer. A complete session is left alone: changing a password or
 * enrolling MFA later never lowers or re-checks it.
 */
final readonly class SessionLoginStageAdvancer implements AdvancesLoginStage
{
    public function __construct(private Container $container, private LoginStageAdvancer $advancer) {}

    public function advance(UserRecord $user): void
    {
        /** @var Session $session */
        $session = $this->container->make('session.store');
        $stage = SessionStage::tryFrom((string) $session->get(SessionKeys::STAGE));
        if ($stage === SessionStage::PasswordChange || $stage === SessionStage::MfaEnrollment) {
            $this->advancer->advance($user, $session);
        }
    }
}
