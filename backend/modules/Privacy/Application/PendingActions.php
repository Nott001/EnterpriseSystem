<?php

declare(strict_types=1);

namespace Modules\Privacy\Application;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Privacy\Application\Dsars\DsarPresenter;
use Modules\Privacy\Application\Retention\RunRetention;
use Modules\Privacy\Contracts\PrivacyPendingActions;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;
use Modules\Privacy\Infrastructure\Incidents\IncidentStore;
use Modules\Shared\Domain\Clock;

final readonly class PendingActions implements PrivacyPendingActions
{
    public function __construct(private IncidentStore $incidents, private Clock $clock) {}

    public function openBreachDeadlines(): array
    {
        return array_map(fn (\stdClass $i): array => ['ulid' => (string) $i->ulid, 'deadline_at' => (string) DsarPresenter::iso($i->npc_deadline_at)], $this->incidents->awaitingNpc());
    }

    public function dsarsDueWithinDays(int $days): int
    {
        $now = $this->clock->now();

        return DB::table('prv_dsars')->whereIn('status', ['received', 'verified', 'in_progress'])
            ->where('due_at', '>=', DsarStore::ts($now))->where('due_at', '<', DsarStore::ts($now->modify("+{$days} days")))->count();
    }

    public function dsarsOverdue(): int
    {
        return DB::table('prv_dsars')->whereIn('status', ['received', 'verified', 'in_progress'])->where('due_at', '<', DsarStore::ts($this->clock->now()))->count();
    }

    public function retentionFailures(): int
    {
        $last = Cache::get(RunRetention::FAILURES_KEY);

        return is_array($last) && is_array($last['categories'] ?? null) ? count($last['categories']) : 0;
    }
}
