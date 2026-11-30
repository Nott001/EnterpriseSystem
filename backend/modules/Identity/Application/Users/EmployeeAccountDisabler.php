<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Users;

use Modules\Identity\Contracts\UserAccounts;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Shared\Application\TransactionManager;

/**
 * OPS-03: the Employees module disables a separated employee's account in its own transaction (a nested
 * transaction here becomes a savepoint, so the caller's rollback undoes it).
 *
 * Unlike the admin action, this does not stop at the Super Admin minimum: a departed employee must lose access
 * even if that leaves no active Super Admin; `iam:create-super-admin` can then create one.
 */
final readonly class EmployeeAccountDisabler implements UserAccounts
{
    public function __construct(
        private UserRepository $users,
        private TransactionManager $transactions,
        private UserAdministration $administration,
    ) {}

    public function disableForEmployee(string $employeeUlid, string $reason): void
    {
        $this->transactions->run(function () use ($employeeUlid, $reason): void {
            $id = UserRecord::query()->where('employee_ulid', $employeeUlid)->value('id');
            if ($id === null) {
                return;
            }
            $user = $this->users->lockForUpdate((int) $id);
            if ($user === null || ! $user->isActive()) {
                return;
            }
            $this->administration->disableLocked($user, $reason);
        });
    }
}
