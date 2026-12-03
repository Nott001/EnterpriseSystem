<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\LegalHolds;

use Illuminate\Support\Facades\DB;
use Modules\Privacy\Domain\LegalHold;

/** GET /privacy/legal-holds: active and released holds, newest first. */
final readonly class ListHolds
{
    /** @return list<LegalHold> */
    public function all(): array
    {
        $holds = DB::table('prv_legal_holds')
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->get()
            ->map(static fn (object $row): LegalHold => new LegalHold(
                (string) $row->ulid,
                (string) $row->subject_type,
                (string) $row->subject_ulid,
                (string) $row->reason,
                (string) $row->placed_by,
                LegalHold::utc((string) $row->placed_at),
                $row->released_by === null ? null : (string) $row->released_by,
                $row->released_at === null ? null : LegalHold::utc((string) $row->released_at),
            ))
            ->values()
            ->all();

        return array_values($holds);
    }
}
