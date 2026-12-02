<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Projections;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Domain\Clock;

/**
 * The idempotency ledger of the projections (spec 11 §2, ADR 035 item 5). The key is the ULID of the projected
 * fact (a sale, a refund, a pay entry), so a duplicate event and a rebuild share one ledger.
 */
final readonly class ProcessedEvents
{
    public function __construct(private Clock $clock) {}

    /**
     * Runs $apply and records the marker in one transaction, unless the marker exists.
     *
     * @param  callable(): void  $apply
     * @return bool False when the fact was already projected.
     */
    public function once(string $factUlid, string $listener, callable $apply): bool
    {
        return DB::transaction(function () use ($factUlid, $listener, $apply): bool {
            $inserted = DB::table('rpt_processed_events')->insertOrIgnore([
                'event_ulid' => $factUlid, 'listener' => $listener, 'processed_at' => $this->clock->now()->format('Y-m-d H:i:s.u'),
            ]);
            if ($inserted === 0) {
                return false;
            }
            $apply();

            return true;
        });
    }

    public function has(string $factUlid, string $listener): bool
    {
        return DB::table('rpt_processed_events')->where('event_ulid', $factUlid)->where('listener', $listener)->exists();
    }

    /** @param list<string> $factUlids */
    public function forget(array $factUlids, string $listener): void
    {
        foreach (array_chunk($factUlids, 500) as $chunk) {
            DB::table('rpt_processed_events')->where('listener', $listener)->whereIn('event_ulid', $chunk)->delete();
        }
    }
}
