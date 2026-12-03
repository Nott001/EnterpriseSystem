<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\LegalHolds;

use Illuminate\Support\Facades\DB;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Privacy\Domain\LegalHold;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;

/** POST /privacy/legal-holds: one active hold per subject (ADR 037 item 16). */
final readonly class PlaceHold
{
    public function __construct(
        private TransactionManager $transactions,
        private AuditLogger $audit,
        private Clock $clock,
        private UlidGenerator $ulids,
    ) {}

    public function handle(string $subjectType, string $subjectUlid, string $reason, string $actorUlid): LegalHold
    {
        return $this->transactions->run(function () use ($subjectType, $subjectUlid, $reason, $actorUlid): LegalHold {
            $active = DB::table('prv_legal_holds')
                ->where('subject_type', $subjectType)
                ->where('subject_ulid', $subjectUlid)
                ->whereNull('released_at')
                ->lockForUpdate()
                ->first();

            if ($active !== null) {
                throw new Conflict('LEGAL_HOLD_ACTIVE', 'This subject already has an active legal hold.');
            }

            $now = $this->clock->now();
            $ulid = $this->ulids->generate()->value;

            DB::table('prv_legal_holds')->insert([
                'ulid' => $ulid,
                'subject_type' => $subjectType,
                'subject_ulid' => $subjectUlid,
                'reason' => $reason,
                'placed_by' => $actorUlid,
                'placed_at' => $now->format('Y-m-d H:i:s.u'),
                'released_by' => null,
                'released_at' => null,
            ]);

            $this->audit->record(
                'privacy.legal_hold_placed',
                new AuditSubject('privacy.legal_hold', $ulid),
                [],
                ['subject_type' => $subjectType, 'active' => true],
                $reason,
            );

            return new LegalHold($ulid, $subjectType, $subjectUlid, $reason, $actorUlid, $now);
        });
    }
}
