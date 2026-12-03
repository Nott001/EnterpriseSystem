<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\LegalHolds;

use Illuminate\Support\Facades\DB;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Privacy\Domain\LegalHold;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;

/** POST /privacy/legal-holds/{id}/release: sets the release, never deletes the row (ADR 036 item 16). */
final readonly class ReleaseHold
{
    public function __construct(
        private TransactionManager $transactions,
        private AuditLogger $audit,
        private Clock $clock,
    ) {}

    public function handle(string $ulid, string $reason, string $actorUlid): LegalHold
    {
        return $this->transactions->run(function () use ($ulid, $reason, $actorUlid): LegalHold {
            $row = DB::table('prv_legal_holds')->where('ulid', $ulid)->lockForUpdate()->first() ?? throw new NotFound;

            if ($row->released_at !== null) {
                throw new Conflict('LEGAL_HOLD_ALREADY_RELEASED', 'This legal hold was already released.');
            }

            $now = $this->clock->now();

            DB::table('prv_legal_holds')->where('id', $row->id)->update([
                'released_by' => $actorUlid,
                'released_at' => $now->format('Y-m-d H:i:s.u'),
            ]);

            $this->audit->record(
                'privacy.legal_hold_released',
                new AuditSubject('privacy.legal_hold', $ulid),
                ['active' => true],
                ['active' => false],
                $reason,
            );

            return new LegalHold(
                (string) $row->ulid,
                (string) $row->subject_type,
                (string) $row->subject_ulid,
                (string) $row->reason,
                (string) $row->placed_by,
                LegalHold::utc((string) $row->placed_at),
                $actorUlid,
                $now,
            );
        });
    }
}
