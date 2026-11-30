<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Roles;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** AC-06: at least one and at most three active Super Admins. */
final class SuperAdminRules
{
    public const ROLE = 'SUPER_ADMIN';

    public const MIN = 1;

    public const MAX = 3;

    public static function assertCountAfterChange(int $activeSuperAdminsAfter): void
    {
        if ($activeSuperAdminsAfter < self::MIN) {
            throw new DomainRuleViolation('SUPER_ADMIN_LIMIT', 'There must always be at least one active Super Admin.');
        }
        if ($activeSuperAdminsAfter > self::MAX) {
            throw new DomainRuleViolation('SUPER_ADMIN_LIMIT', 'There can be at most three active Super Admins.');
        }
    }
}
