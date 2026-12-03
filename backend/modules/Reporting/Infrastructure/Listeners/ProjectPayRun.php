<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Payroll\Contracts\Events\PayRunReleased;
use Modules\Reporting\Application\Projections\PayrollProjection;

/** Projects a released run's entries after commit, on the queue (ADR 035 item 4). */
final class ProjectPayRun implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(private readonly PayrollProjection $projection) {}

    public function handle(PayRunReleased $event): void
    {
        $this->projection->released($event->runUlid);
    }
}
