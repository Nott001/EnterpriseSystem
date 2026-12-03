<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Reporting\Application\Exports\RunExport;

/** One queued CSV export (ADR 035 item 12). RunExport records its own failure, so the job never retries. */
final class RunExportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly string $exportUlid) {}

    public function handle(RunExport $run): void
    {
        $run($this->exportUlid);
    }
}
