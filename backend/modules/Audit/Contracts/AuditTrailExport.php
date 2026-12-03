<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

/**
 * The audit trail as export rows, for Reporting's pipeline (spec 11 §4, ADR 035 item 15; columns from ADR 026
 * item 10). Never changes or hashes. Values are raw: the caller guards CSV cells.
 */
interface AuditTrailExport
{
    /** @return list<string> */
    public function columns(): array;

    /**
     * Rows matching the Audit Log viewer's filters (from, to, actor, module, action, subject_type, subject_id,
     * outcome, ip). Invalid filters throw a ValidationException.
     *
     * @param  array<string, string>  $filter
     */
    public function count(array $filter): int;

    /**
     * Calls $onRow with one list of cells per entry, oldest first.
     *
     * @param  array<string, string>  $filter
     * @param  callable(list<string>): void  $onRow
     */
    public function each(array $filter, callable $onRow): void;
}
