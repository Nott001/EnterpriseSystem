<?php

declare(strict_types=1);

namespace Modules\Audit\Infrastructure;

use Modules\Audit\Application\AuditLogEntry;
use Modules\Audit\Application\AuditLogFilter;
use Modules\Audit\Application\AuditLogReader;
use Modules\Audit\Contracts\ActorDirectory;
use Modules\Audit\Contracts\AuditTrailExport;

/** The audit trail as export rows (ADR 035 item 15). */
final readonly class AuditTrailExportAdapter implements AuditTrailExport
{
    public const COLUMNS = ['occurred_at', 'id', 'actor_id', 'actor_name', 'actor_roles', 'action', 'subject_type', 'subject_id', 'outcome', 'ip', 'trace_id', 'reason'];

    private const CHUNK = 1000;

    public function __construct(private AuditLogReader $reader, private ActorDirectory $actors) {}

    public function columns(): array
    {
        return self::COLUMNS;
    }

    public function count(array $filter): int
    {
        $parsed = AuditLogFilter::fromInput($filter, $this->actors);

        return $parsed->matchesNothing ? 0 : $this->reader->count($parsed);
    }

    public function each(array $filter, callable $onRow): void
    {
        $parsed = AuditLogFilter::fromInput($filter, $this->actors);
        if ($parsed->matchesNothing) {
            return;
        }
        $this->reader->chunk($parsed, self::CHUNK, function (array $entries) use ($onRow): void {
            foreach (AuditLogEntry::nameAll($entries, $this->actors) as $e) {
                $onRow([
                    $e->occurredAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
                    $e->ulid, $e->actorUlid ?? '', $e->actorName ?? '', implode(',', $e->actorRoles), $e->action,
                    $e->subjectType ?? '', $e->subjectUlid ?? '', $e->outcome, $e->ip ?? '', $e->traceId ?? '', $e->reason ?? '',
                ]);
            }
        });
    }
}
