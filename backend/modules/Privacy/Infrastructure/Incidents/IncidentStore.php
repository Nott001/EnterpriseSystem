<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure\Incidents;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\Paginator;

/** Persistence for `prv_incidents` and the append-only `prv_incident_events` (01b §6.8, ADR 037 item 21). */
final class IncidentStore
{
    /** @param array<string, mixed> $row */
    public function insert(array $row): int
    {
        return (int) DB::table('prv_incidents')->insertGetId($row);
    }

    public function find(string $ulid, bool $lock = false): \stdClass
    {
        $query = DB::table('prv_incidents')->where('ulid', $ulid);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? throw new NotFound('NOT_FOUND', 'This incident does not exist.');
    }

    /** @param array<string, mixed> $changes */
    public function update(\stdClass $row, array $changes, DateTimeImmutable $now): void
    {
        $updated = DB::table('prv_incidents')->where('id', $row->id)->where('version', $row->version)
            ->update($changes + ['version' => (int) $row->version + 1, 'updated_at' => DsarStore::ts($now)]);
        if ($updated !== 1) {
            throw new PreconditionFailed('ETAG_MISMATCH');
        }
    }

    public function event(int $incidentId, string $actor, string $action, string $note, DateTimeImmutable $at): void
    {
        DB::table('prv_incident_events')->insert([
            'incident_id' => $incidentId, 'actor_ulid' => $actor, 'action' => $action, 'note' => $note, 'occurred_at' => DsarStore::ts($at),
        ]);
    }

    public function hasEvent(int $incidentId, string $action): bool
    {
        return DB::table('prv_incident_events')->where('incident_id', $incidentId)->where('action', $action)->exists();
    }

    /** @return list<\stdClass> */
    public function events(int $incidentId): array
    {
        /** @var list<\stdClass> */
        return DB::table('prv_incident_events')->where('incident_id', $incidentId)->orderBy('id')->get()->values()->all();
    }

    /** @return list<\stdClass> Open breaches whose NPC notification is still outstanding. */
    public function awaitingNpc(): array
    {
        /** @var list<\stdClass> */
        return DB::table('prv_incidents')->where('is_personal_data_breach', true)->where('status', '!=', 'closed')
            ->whereNull('npc_notified_at')->orderBy('npc_deadline_at')->get()->values()->all();
    }

    public function page(ListQuery $query): Paginator
    {
        $builder = DB::table('prv_incidents');
        if (isset($query->filters['status'])) {
            $builder->where('status', $query->filters['status']);
        }
        if (isset($query->filters['is_personal_data_breach'])) {
            $builder->where('is_personal_data_breach', in_array($query->filters['is_personal_data_breach'], ['1', 'true'], true));
        }
        $total = (clone $builder)->count();
        foreach ($query->sort as $sort) {
            $builder->orderBy($sort['field'], $sort['dir']);
        }

        return new Paginator($builder->orderByDesc('id')->forPage($query->pageNumber, $query->pageSize)->get()->all(), $query->pageNumber, $query->pageSize, $total);
    }
}
