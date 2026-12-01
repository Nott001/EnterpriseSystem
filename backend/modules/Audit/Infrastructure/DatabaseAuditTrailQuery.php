<?php

declare(strict_types=1);

namespace Modules\Audit\Infrastructure;

use Illuminate\Support\Facades\DB;
use Modules\Audit\Contracts\ActorDirectory;
use Modules\Audit\Contracts\AuditEntry;
use Modules\Audit\Contracts\AuditTrailQuery;
use Modules\Audit\Contracts\SubjectHistoryEntry;

final class DatabaseAuditTrailQuery implements AuditTrailQuery
{
    public function __construct(private readonly ActorDirectory $actors) {}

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

    public function forSubject(string $subjectType, string $subjectUlid, int $limit): array
    {
        if ($limit < 1) {
            return [];
        }

        $rows = DB::table('aud_logs')
            ->select(['action', 'outcome', 'occurred_at', 'actor_user_ulid', 'changes', 'reason'])
            ->where('subject_type', $subjectType)
            ->where('subject_ulid', $subjectUlid)
            ->orderByDesc('id')
            ->limit(min($limit, 100))
            ->get();

        $actorUlids = array_values(array_unique(array_map('strval', array_filter($rows->pluck('actor_user_ulid')->all()))));
        $names = $actorUlids === [] ? [] : $this->actors->displayNames($actorUlids);

        return array_values($rows->map(function (object $r) use ($names): SubjectHistoryEntry {
            $actor = $r->actor_user_ulid === null ? null : (string) $r->actor_user_ulid;
            /** @var array<string, mixed>|null $changes */
            $changes = $r->changes === null ? null : json_decode((string) $r->changes, true, 512, JSON_THROW_ON_ERROR);

            return new SubjectHistoryEntry(
                (string) $r->action,
                (string) $r->outcome,
                new \DateTimeImmutable((string) $r->occurred_at, new \DateTimeZone('UTC')),
                $actor,
                $actor === null ? null : ($names[$actor] ?? null),
                $changes,
                $r->reason === null ? null : (string) $r->reason,
            );
        })->all());
    }
}
