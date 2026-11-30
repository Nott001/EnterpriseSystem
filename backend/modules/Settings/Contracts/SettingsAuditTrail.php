<?php

declare(strict_types=1);

namespace Modules\Settings\Contracts;

/**
 * The audit trail as Settings sees it. Settings may depend on Shared only (01 §2), so the application layer
 * binds this port to the Audit module's logger (same inversion as ADR 026 item 15).
 *
 * Runs inside the caller's transaction (LOG-01): the audit row commits or rolls back with the settings change.
 */
interface SettingsAuditTrail
{
    /**
     * @param  string  $action  Lowercase dotted code, e.g. "settings.updated".
     * @param  string  $subjectType  e.g. "settings.company" or "privacy_notice".
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(string $action, string $subjectType, ?string $subjectUlid, array $before, array $after): void;
}
