<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

interface UserAccounts
{
    /**
     * OPS-03: disable the account linked to an employee (e.g. on separation). Runs in the caller's transaction,
     * deletes the account's sessions, records user.disabled and raises UserDisabled. Does nothing when no
     * account is linked.
     */
    public function disableForEmployee(string $employeeUlid, string $reason): void;
}
