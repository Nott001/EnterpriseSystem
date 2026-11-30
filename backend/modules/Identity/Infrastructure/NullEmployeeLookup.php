<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure;

use Modules\Identity\Contracts\EmployeeLookup;
use Modules\Identity\Contracts\EmployeeSummary;

/** Until spec 07 provides employees (ADR 024). */
final class NullEmployeeLookup implements EmployeeLookup
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function find(string $employeeUlid): ?EmployeeSummary
    {
        return null;
    }

    public function search(string $q, int $limit = 10): array
    {
        return [];
    }
}
