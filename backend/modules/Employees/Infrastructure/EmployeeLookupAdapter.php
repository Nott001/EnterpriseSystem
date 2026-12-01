<?php

declare(strict_types=1);

namespace Modules\Employees\Infrastructure;

use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Identity\Contracts\EmployeeLookup;
use Modules\Identity\Contracts\EmployeeSummary as IdentityEmployeeSummary;

/** Identity's view of employees, for linking accounts (ADR 024): directory fields only. */
final readonly class EmployeeLookupAdapter implements EmployeeLookup
{
    public function __construct(private EmployeeDirectory $directory) {}

    public function isAvailable(): bool
    {
        return true;
    }

    public function find(string $employeeUlid): ?IdentityEmployeeSummary
    {
        $e = $this->directory->find($employeeUlid);

        return $e === null ? null : new IdentityEmployeeSummary($e->ulid, $e->employeeNo, $e->displayName);
    }

    public function search(string $q, int $limit = 10): array
    {
        return array_map(
            fn ($e) => new IdentityEmployeeSummary($e->ulid, $e->employeeNo, $e->displayName),
            $this->directory->search($q, $limit),
        );
    }
}
