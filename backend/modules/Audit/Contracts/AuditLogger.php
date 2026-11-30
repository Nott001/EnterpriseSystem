<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

/** Writes one hash-chained row to the audit trail (LOG-01, LOG-02). */
interface AuditLogger
{
    /**
     * Runs inside the caller's transaction (opens one if none), so the row commits or rolls back with
     * the business change. Fields classified PI/SPI and secret-like keys are redacted; unchanged keys
     * are left out of `changes`.
     *
     * @param  string  $action  Lowercase dotted code, e.g. "employee.updated".
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return string The new row's ULID.
     */
    public function record(
        string $action,
        ?AuditSubject $subject = null,
        array $before = [],
        array $after = [],
        ?string $reason = null,
        AuditOutcome $outcome = AuditOutcome::Success,
    ): string;
}
