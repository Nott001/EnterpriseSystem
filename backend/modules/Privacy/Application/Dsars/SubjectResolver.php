<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Dsars;

use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Shared\Application\Privacy\SubjectRef;

/** Fills in the other side of a DSAR subject through the account link (ADR 037 item 4). */
final readonly class SubjectResolver
{
    public function __construct(private UserDirectory $users, private EmployeeDirectory $employees) {}

    public function resolve(?string $employeeUlid, ?string $userUlid): SubjectRef
    {
        $employeeUlid ??= $userUlid === null ? null : $this->users->employeeUlidFor($userUlid);
        $userUlid ??= $employeeUlid === null ? null : $this->users->userUlidFor($employeeUlid);

        return new SubjectRef($employeeUlid, $userUlid);
    }

    public function exists(?string $employeeUlid, ?string $userUlid): bool
    {
        if ($employeeUlid !== null && $this->employees->find($employeeUlid) === null) {
            return false;
        }

        return $userUlid === null || $this->users->displayNames([$userUlid]) !== [];
    }

    public function displayName(?string $employeeUlid, ?string $userUlid): ?string
    {
        if ($employeeUlid !== null && ($employee = $this->employees->find($employeeUlid)) !== null) {
            return $employee->displayName;
        }

        return $userUlid === null ? null : ($this->users->displayNames([$userUlid])[$userUlid] ?? null);
    }
}
