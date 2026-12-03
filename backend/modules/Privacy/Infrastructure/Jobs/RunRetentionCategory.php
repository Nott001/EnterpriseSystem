<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Privacy\Application\Retention\RunRetention;

/** One queued retention category (ADR 036 item 17). Failures are logged by the runner for the privacy center. */
final class RunRetentionCategory implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly string $category, public readonly string $runUlid) {}

    public function handle(RunRetention $runner): void
    {
        $runner->runCategories([$this->category], false, $this->runUlid);
    }
}
