<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Dsars;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Privacy\Domain\Dsar;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;

/** POST /privacy/dsars/{id}/close (ADR 037 item 12): completes a verified request. */
final readonly class CloseDsar
{
    public function __construct(
        private TransactionManager $transactions,
        private DsarStore $store,
        private AuditLogger $audit,
        private Clock $clock,
    ) {}

    public function handle(string $ulid, string $actor): void
    {
        $this->transactions->run(function () use ($ulid, $actor): void {
            $dsar = $this->store->find($ulid, lock: true);
            Dsar::assertTransition((string) $dsar->status, 'completed');
            if ($dsar->type === 'erasure' && ! $this->store->hasEvent((int) $dsar->id, 'anonymized') && ! $this->store->hasEvent((int) $dsar->id, 'held')) {
                throw new Conflict('DSAR_ERASURE_NOT_RUN', 'Run the anonymizer before closing an erasure request.');
            }
            $now = $this->clock->now();
            $this->store->update($dsar, ['status' => 'completed', 'closed_at' => DsarStore::ts($now)], $now);
            $this->store->event((int) $dsar->id, $actor, 'completed', null, $now);
            $this->audit->record('privacy.dsar_closed', new AuditSubject('privacy.dsar', $ulid), ['status' => $dsar->status], ['status' => 'completed', 'type' => $dsar->type]);
        });
    }
}
