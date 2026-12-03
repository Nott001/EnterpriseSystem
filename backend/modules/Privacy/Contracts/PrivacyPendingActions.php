<?php

declare(strict_types=1);

namespace Modules\Privacy\Contracts;

/** What the DPO must act on, for the dashboard's Pending actions widget (ADR 037 item 24). */
interface PrivacyPendingActions
{
    /** @return list<array{ulid: string, deadline_at: string}> Open breaches awaiting the NPC notification. */
    public function openBreachDeadlines(): array;

    public function dsarsDueWithinDays(int $days): int;

    public function dsarsOverdue(): int;

    /** Categories that failed in the last full retention run. */
    public function retentionFailures(): int;
}
