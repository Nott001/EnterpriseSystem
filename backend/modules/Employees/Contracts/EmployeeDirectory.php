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

    /** Employees in the payroll group who were employed at any point in the inclusive date range.
     *
     * @return list<EmployeeSummary>
     */
    public function employedDuringPayrollPeriod(string $group, \DateTimeImmutable $start, \DateTimeImmutable $end): array;

    /**
     * Every employee who is not anonymized, for headcount projections (spec 11 §2, ADR 035 item 7).
     *
     * @return list<array{ulid: string, department_ulid: string, employment_status: string, status: string, date_hired: string, date_separated: ?string}>
     */
    public function roster(): array;

    /**
     * The Employee List report (spec 11 §3.1): directory fields, never personal or pay data. Filters as GET /employees
     * except gov_id: q, status, employment_status, department and position (ULIDs), city, province. Sort fields:
     * employee_no, surname, date_hired. Invalid filters throw InvalidQueryParameter.
     *
     * @param  array<string, string>  $filters
     * @param  list<array{field: string, dir: 'asc'|'desc'}>  $sort
     * @return array{rows: list<array{id: string, employee_no: string, display_name: string, department: string, position: string, status: string, employment_status: string, date_hired: string, city: ?string, province: ?string}>, total: int}
     */
    public function report(array $filters, array $sort, int $page, int $size): array;

    /**
     * Government IDs for the remittance report. Masked ("•••• 1234") unless $reveal; the caller checks the reveal
     * permission. Unknown ULIDs are left out.
     *
     * @param  list<string>  $ulids
     * @return array<string, array{sss: ?string, tin: ?string, philhealth: ?string, pagibig: ?string}>
     */
    public function governmentIds(array $ulids, bool $reveal): array;

    /** @return array<string, string> Department ULID => name, every department (active or not), by name. */
    public function departmentNames(): array;
}
