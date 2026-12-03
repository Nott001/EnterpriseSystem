<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Reporting\Privacy\ExportRetentionHandler;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Domain\Clock;

/** reporting:purge-exports, hourly: deletes export files and rows through the retention rule (ADR 035 item 13). */
final class PurgeExportsCommand extends Command
{
    protected $signature = 'reporting:purge-exports';

    protected $description = 'Delete export files and records past the export retention window';

    public function handle(ExportRetentionHandler $handler, RetentionRules $rules, Clock $clock): int
    {
        $rule = $rules->active($handler->category());
        $days = $rule === null ? 1 : $rule->retainDays;

        $this->info($handler->dispose($days, HeldSubjects::none(), $clock->now(), 500)->count.' exports purged.');

        return self::SUCCESS;
    }
}
