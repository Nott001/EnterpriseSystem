<?php

declare(strict_types=1);

namespace Modules\Audit\Infrastructure;

use Illuminate\Support\Facades\DB;
use Modules\Audit\Contracts\AuditEntry;
use Modules\Audit\Contracts\AuditTrailQuery;

final class DatabaseAuditTrailQuery implements AuditTrailQuery
{
    public function recentForUser(string $userUlid, array $actions, int $limit): array
    {
        if ($actions === [] || $limit < 1) {
            return [];
        }

        $rows = DB::table('aud_logs')
            ->select(['action', 'outcome', 'occurred_at', 'ip'])
            ->whereIn('action', $actions)
            ->where(fn ($q) => $q->where('actor_user_ulid', $userUlid)
                ->orWhere(fn ($s) => $s->where('subject_type', 'user')->where('subject_ulid', $userUlid)))
            ->orderByDesc('id')
            ->limit(min($limit, 100))
            ->get();

        return array_values($rows->map(fn (object $r) => new AuditEntry(
            (string) $r->action,
            (string) $r->outcome,
            new \DateTimeImmutable((string) $r->occurred_at, new \DateTimeZone('UTC')),
            $r->ip === null ? null : (string) $r->ip,
        ))->all());
    }
}
