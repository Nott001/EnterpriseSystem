<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Reporting\Application\Exports\PurgeExports;

/** reporting:purge-exports, hourly (ADR 035 item 13). */
final class PurgeExportsCommand extends Command
{
    protected $signature = 'reporting:purge-exports';

    protected $description = 'Delete export files and records older than the export TTL';

    public function handle(PurgeExports $purge): int
    {
        $this->info($purge().' exports purged.');

        return self::SUCCESS;
    }
}
