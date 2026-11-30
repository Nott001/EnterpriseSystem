<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/** Base for object-level authorization rules (AC-03), e.g. "an employee may read only their own payslips". */
abstract class Policy
{
    abstract public function allows(UserIdentity $user, string $ability, mixed $subject): bool;
}
