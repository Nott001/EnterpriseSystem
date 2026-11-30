<?php

declare(strict_types=1);

namespace Modules\Audit\Infrastructure;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Modules\Audit\Application\AuditLogEntry;
use Modules\Audit\Application\AuditLogFilter;
use Modules\Audit\Application\AuditLogReader;

/** aud_logs for the viewer. Exact, bound comparisons only; `module` is a range on the indexed action column. */
final readonly class DatabaseAuditLogReader implements AuditLogReader
{
    public function __construct(private ConnectionResolverInterface $db) {}

    public function count(AuditLogFilter $filter): int
    {
        return $this->filtered($filter)->count();
    }

    public function page(AuditLogFilter $filter, bool $newestFirst, int $number, int $size): array
    {
        $dir = $newestFirst ? 'desc' : 'asc';
        $rows = $this->filtered($filter)
            ->orderBy('occurred_at', $dir)
            ->orderBy('id', $dir)
            ->forPage($number, $size)
            ->get();

        return array_values($rows->map(fn (object $r): AuditLogEntry => self::entry($r))->all());
    }

    public function find(string $ulid): ?AuditLogEntry
    {
        $row = $this->table()->where('ulid', $ulid)->first();

        return $row === null ? null : self::entry($row);
    }

    public function chunk(AuditLogFilter $filter, int $chunkSize, callable $each): void
    {
        $this->filtered($filter)->chunkById($chunkSize, function ($rows) use ($each): void {
            $each(array_values($rows->map(fn (object $r): AuditLogEntry => self::entry($r))->all()));
        });
    }

    private function table(): Builder
    {
        return $this->db->connection()->table('aud_logs');
    }

    private function filtered(AuditLogFilter $f): Builder
    {
        $q = $this->table();
        $utc = new \DateTimeZone('UTC');
        if ($f->matchesNothing) {
            $q->whereRaw('1 = 0');
        }
        if ($f->from !== null) {
            $q->where('occurred_at', '>=', $f->from->setTimezone($utc)->format('Y-m-d H:i:s.u'));
        }
        if ($f->to !== null) {
            $q->where('occurred_at', '<', $f->to->setTimezone($utc)->format('Y-m-d H:i:s.u'));
        }
        if ($f->actorUlid !== null) {
            $q->where('actor_user_ulid', $f->actorUlid);
        }
        if ($f->module !== null) {
            // "auth" matches "auth" and "auth.*": '/' sorts right after '.', so the range holds exactly "auth.…".
            $module = $f->module;
            $q->where(fn (Builder $m) => $m->where('action', $module)
                ->orWhere(fn (Builder $r) => $r->where('action', '>=', $module.'.')->where('action', '<', $module.'/')));
        }
        if ($f->action !== null) {
            $q->where('action', $f->action);
        }
        if ($f->subjectType !== null) {
            $q->where('subject_type', $f->subjectType);
        }
        if ($f->subjectUlid !== null) {
            $q->where('subject_ulid', $f->subjectUlid);
        }
        if ($f->outcome !== null) {
            $q->where('outcome', $f->outcome);
        }
        if ($f->ip !== null) {
            $q->where('ip', $f->ip);
        }

        return $q;
    }

    private static function entry(object $r): AuditLogEntry
    {
        $roles = $r->actor_role === null || $r->actor_role === '' ? [] : explode(',', (string) $r->actor_role);
        /** @var array<string, mixed>|null $changes */
        $changes = $r->changes === null ? null : json_decode((string) $r->changes, true, 512, JSON_THROW_ON_ERROR);

        return new AuditLogEntry(
            ulid: (string) $r->ulid,
            occurredAt: new \DateTimeImmutable((string) $r->occurred_at, new \DateTimeZone('UTC')),
            actorUlid: self::str($r->actor_user_ulid),
            actorRoles: array_values($roles),
            action: (string) $r->action,
            subjectType: self::str($r->subject_type),
            subjectUlid: self::str($r->subject_ulid),
            outcome: (string) $r->outcome,
            ip: self::str($r->ip),
            userAgent: self::str($r->user_agent),
            terminalUlid: self::str($r->terminal_ulid),
            traceId: self::str($r->trace_id),
            reason: self::str($r->reason),
            changes: $changes,
            prevHash: (string) $r->prev_hash,
            hash: (string) $r->hash,
        );
    }

    private static function str(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
