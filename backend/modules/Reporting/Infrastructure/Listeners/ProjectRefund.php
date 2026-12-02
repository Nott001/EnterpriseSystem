<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Reporting\Application\Projections\SalesProjection;
use Modules\Sales\Contracts\Events\RefundIssued;

/** Projects RefundIssued after commit, on the queue (ADR 035 item 4). Duplicates are skipped (item 5). */
final class ProjectRefund implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(private readonly SalesProjection $projection) {}

    public function handle(RefundIssued $event): void
    {
        $this->projection->refunded($event->refundUlid);
    }
}
