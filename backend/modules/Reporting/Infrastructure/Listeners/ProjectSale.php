<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Reporting\Application\Projections\SalesProjection;
use Modules\Sales\Contracts\Events\SaleCompleted;

/** Projects SaleCompleted after commit, on the queue (ADR 035 item 4). Duplicates are skipped (item 5). */
final class ProjectSale implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(private readonly SalesProjection $projection) {}

    public function handle(SaleCompleted $event): void
    {
        $this->projection->completed($event->saleUlid);
    }
}
