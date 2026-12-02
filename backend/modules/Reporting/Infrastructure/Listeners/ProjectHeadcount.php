<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Employees\Contracts\Events\EmployeeArchived;
use Modules\Employees\Contracts\Events\EmployeeRegistered;
use Modules\Employees\Contracts\Events\EmployeeUpdated;
use Modules\Reporting\Application\Projections\HeadcountProjection;

/** Recomputes today's headcount after an employee change (ADR 035 item 7). */
final class ProjectHeadcount implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(private readonly HeadcountProjection $projection) {}

    public function handle(EmployeeRegistered|EmployeeUpdated|EmployeeArchived $event): void
    {
        $this->projection->recompute($this->projection->today());
    }
}
