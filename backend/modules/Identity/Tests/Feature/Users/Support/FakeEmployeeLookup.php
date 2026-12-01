<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature\Users\Support;

use Modules\Identity\Contracts\EmployeeLookup;
use Modules\Identity\Contracts\EmployeeSummary;

/** An EmployeeLookup with a fixed set of synthetic employees, so Identity tests don't need the Employees module. */
final class FakeEmployeeLookup implements EmployeeLookup
{
    /** @param array<string, EmployeeSummary> $employees */
    public function __construct(private readonly bool $available = true, private array $employees = []) {}

    public static function install(bool $available = true): self
    {
        $fake = new self($available, [
            EMPLOYEE_A => new EmployeeSummary(EMPLOYEE_A, 'EMP-2026-0001', 'Dela Cruz, Maria S.'),
            EMPLOYEE_B => new EmployeeSummary(EMPLOYEE_B, 'EMP-2026-0002', 'Reyes, Jose P.'),
        ]);
        app()->instance(EmployeeLookup::class, $fake);

        return $fake;
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function find(string $employeeUlid): ?EmployeeSummary
    {
        return $this->employees[$employeeUlid] ?? null;
    }

    public function search(string $q, int $limit = 10): array
    {
        return array_slice(array_values($this->employees), 0, $limit);
    }
}
