<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Reporting\Application\Projections\HeadcountProjection;

/** The nightly headcount snapshot (spec 11 §2): today's rows from the roster. Scheduled in routes/console.php. */
final class HeadcountSnapshotCommand extends Command
{
    protected $signature = 'reporting:headcount-snapshot';

    protected $description = "Write today's headcount projection rows";

    public function handle(HeadcountProjection $projection): int
    {
        $date = $projection->today();
        $projection->recompute($date);
        $this->info("Headcount written for {$date}.");

        return self::SUCCESS;
    }
}
