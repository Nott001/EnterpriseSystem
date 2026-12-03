<?php

declare(strict_types=1);

namespace Modules\Employees\Contracts;

/**
 * The employee directory as export rows, for Reporting's pipeline (spec 11 §4, ADR 035 item 15; columns and rules
 * from ADR 028 item 12). Values are raw: the caller guards CSV cells and checks that every sensitive column is
 * allowed for the requester before asking for it.
 */
interface EmployeeExportRows
{
    /** @return list<string> Every column, in display order. */
    public function columns(): array;

    /** @return list<string> Columns used when the requester picks none. */
    public function defaultColumns(): array;

    /** @return list<string> Permissions any one of which may reveal the column; empty when it isn't sensitive. */
    public function revealPermissions(string $column): array;

    /**
     * Rows matching the GET /employees filters; `gov_id` needs $mayFindByGovernmentId.
     *
     * @param  array<string, string>  $filters
     */
    public function count(array $filters, bool $mayFindByGovernmentId): int;

    /**
     * @param  array<string, string>  $filters
     * @param  list<string>  $columns
     * @return iterable<list<string>> One list of cells per employee, in $columns order, by surname and first name.
     */
    public function rows(array $filters, array $columns, bool $mayFindByGovernmentId): iterable;
}
