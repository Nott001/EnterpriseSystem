<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/**
 * Lets a user account link to an employee. Spec 07 provides the real implementation; until then the null
 * implementation reports isAvailable() = false and the UI hides the field (ADR 024).
 */
interface EmployeeLookup
{
    public function isAvailable(): bool;

    public function find(string $employeeUlid): ?EmployeeSummary;

    /** @return list<EmployeeSummary> */
    public function search(string $q, int $limit = 10): array;
}
