<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure;

use Modules\Shared\Application\PermissionChecker;

/** Deny by default (AC-01) until spec 05 binds role-based permissions. */
final class DenyAllPermissionChecker implements PermissionChecker
{
    public function allows(string $permission): bool
    {
        return false;
    }
}
