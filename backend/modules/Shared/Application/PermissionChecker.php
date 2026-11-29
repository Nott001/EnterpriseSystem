<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

/** Function-level permission check (AC-01, AC-06). Bound to the RBAC implementation in spec 05. */
interface PermissionChecker
{
    public function allows(string $permission): bool;
}
