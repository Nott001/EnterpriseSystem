<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure\Dsars;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\Paginator;

/** Persistence for `prv_dsars`, `prv_dsar_events` and `prv_dsar_attachments` (01b §6.8, ADR 037 items 5–12). */
final class DsarStore
{
    public const TS = 'Y-m-d H:i:s.u';

    /** @param array<string, mixed> $row Plain values; requester fields are encrypted here. */
    public function insert(array $row): int
    {
        $row['requester_name_enc'] = Crypt::encryptString((string) $row['requester_name']);
        $row['requester_contact_enc'] = Crypt::encryptString((string) $row['requester_contact']);
        unset($row['requester_name'], $row['requester_contact']);

        return (int) DB::table('prv_dsars')->insertGetId($row);
    }

    public function find(string $ulid, bool $lock = false): \stdClass
    {
        $query = DB::table('prv_dsars')->where('ulid', $ulid);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? throw new NotFound('NOT_FOUND', 'This request does not exist.');
    }

    /** @param array<string, mixed> $changes */
    public function update(\stdClass $row, array $changes, DateTimeImmutable $now): void
    {
        $updated = DB::table('prv_dsars')->where('id', $row->id)->where('version', $row->version)->update(
            $changes + ['version' => (int) $row->version + 1, 'updated_at' => self::ts($now)],
        );
        if ($updated !== 1) {
            throw new PreconditionFailed('ETAG_MISMATCH');
        }
    }

    public function event(int $dsarId, string $actor, string $action, ?string $note, DateTimeImmutable $at): void
    {
        DB::table('prv_dsar_events')->insert([
            'dsar_id' => $dsarId, 'actor_ulid' => $actor, 'action' => $action, 'note' => $note, 'occurred_at' => self::ts($at),
        ]);
    }

    public function hasEvent(int $dsarId, string $action): bool
    {
        return DB::table('prv_dsar_events')->where('dsar_id', $dsarId)->where('action', $action)->exists();
    }

    /** @return list<\stdClass> */
    public function events(int $dsarId): array
    {
        /** @var list<\stdClass> */
        return DB::table('prv_dsar_events')->where('dsar_id', $dsarId)->orderBy('id')->get()->values()->all();
    }

    /** @param array<string, mixed> $row */
    public function insertAttachment(array $row): void
    {
        DB::table('prv_dsar_attachments')->insert($row);
    }

    /** @return list<\stdClass> */
    public function attachments(int $dsarId): array
    {
        /** @var list<\stdClass> */
        return DB::table('prv_dsar_attachments')->where('dsar_id', $dsarId)->orderBy('id')->get()->values()->all();
    }

    public function attachment(int $dsarId, string $ulid): \stdClass
    {
        return DB::table('prv_dsar_attachments')->where('dsar_id', $dsarId)->where('ulid', $ulid)->first()
            ?? throw new NotFound('NOT_FOUND', 'This attachment does not exist.');
    }

    public function page(ListQuery $query): Paginator
    {
        $builder = DB::table('prv_dsars');
        foreach (['status', 'type'] as $field) {
            if (isset($query->filters[$field])) {
                $builder->where($field, $query->filters[$field]);
            }
        }
        $total = (clone $builder)->count();
        foreach ($query->sort as $sort) {
            $builder->orderBy($sort['field'], $sort['dir']);
        }
        $items = $builder->orderBy('id')->forPage($query->pageNumber, $query->pageSize)->get()->all();

        return new Paginator($items, $query->pageNumber, $query->pageSize, $total);
    }

    /** @return array{name: string, contact: string} */
    public function requester(\stdClass $row): array
    {
        return [
            'name' => Crypt::decryptString((string) $row->requester_name_enc),
            'contact' => Crypt::decryptString((string) $row->requester_contact_enc),
        ];
    }

    public static function ts(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format(self::TS);
    }
}
