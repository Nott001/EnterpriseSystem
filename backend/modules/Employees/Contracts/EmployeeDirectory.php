<?php

declare(strict_types=1);

namespace Modules\Employees\Contracts;

/**
 * What Identity, Payroll and Sales may read about employees (spec 07 §5). Callers enforce their own permissions:
 * this contract does not check who is asking.
 */
interface EmployeeDirectory
{
    public function find(string $ulid): ?EmployeeSummary;

    /**
     * Prefix match on surname, first name or employee number; active employees first, at most $limit (max 50).
     *
     * @return list<EmployeeSummary>
     */
    public function search(string $q, int $limit = 10): array;

    /** Null when there is no such employee. */
    public function payDefaults(string $ulid): ?PayDefaults;

    /**
     * Employees in the payroll group who were employed on $asOf (hired on or before it, not separated before it).
     *
     * @return list<EmployeeSummary>
     */
    public function activeInPayrollGroup(string $group, \DateTimeImmutable $asOf): array;
}
