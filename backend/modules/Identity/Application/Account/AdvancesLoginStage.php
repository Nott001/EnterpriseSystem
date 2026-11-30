<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Account;

use Modules\Identity\Infrastructure\Persistence\UserRecord;

/**
 * Moves a restricted session to the next ADR 018 step after the user completed the current one (forced
 * password change, forced MFA enrolment). A complete session stays complete.
 */
interface AdvancesLoginStage
{
    public function advance(UserRecord $user): void;
}
