<?php

declare(strict_types=1);

namespace Modules\Payroll\Application;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;

/** Records payroll changes (LOG-03: pay run state changes and rule set changes). Pay amounts are Confidential, not PI, so they stay readable in the trail. */
final readonly class PayrollAudit
{
    public function __construct(private AuditLogger $audit) {}

    /** @param array<string, mixed> $after */
    public function created(string $action, string $type, string $ulid, array $after): void
    {
        $this->audit->record($action, new AuditSubject($type, $ulid), [], $after);
    }

    /**
     * Records only when something changed. Returns whether it recorded.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function changed(string $action, string $type, string $ulid, array $before, array $after, ?string $reason = null): bool
    {
        $keys = [];
        foreach ($after as $key => $value) {
            if (! array_key_exists($key, $before) || $before[$key] !== $value) {
                $keys[] = $key;
            }
        }
        if ($keys === []) {
            return false;
        }
        $pick = array_flip($keys);
        $this->audit->record($action, new AuditSubject($type, $ulid), array_intersect_key($before, $pick), array_intersect_key($after, $pick), $reason);

        return true;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function event(string $action, string $type, string $ulid, array $before = [], array $after = [], ?string $reason = null): void
    {
        $this->audit->record($action, new AuditSubject($type, $ulid), $before, $after, $reason);
    }
}
