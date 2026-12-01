<?php

declare(strict_types=1);

namespace Modules\Audit\Http;

use Modules\Audit\Application\AuditLogEntry;

final class AuditLogPresenter
{
    /** @return array<string, mixed> */
    public static function item(AuditLogEntry $e): array
    {
        return [
            'id' => $e->ulid,
            'occurred_at' => $e->occurredAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'actor' => ['id' => $e->actorUlid, 'name' => $e->actorName, 'roles' => $e->actorRoles],
            'action' => $e->action,
            'module' => $e->module(),
            'subject_type' => $e->subjectType,
            'subject_id' => $e->subjectUlid,
            'outcome' => $e->outcome,
            'ip' => $e->ip,
            'trace_id' => $e->traceId,
            'reason' => $e->reason,
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(AuditLogEntry $e): array
    {
        return self::item($e) + [
            'user_agent' => $e->userAgent,
            'terminal_id' => $e->terminalUlid,
            'changes' => $e->changes,
            'prev_hash' => $e->prevHash,
            'hash' => $e->hash,
        ];
    }
}
