<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Privacy\Application\Retention\RunRetention;

/** privacy:retention {--dry-run}: nightly disposal with a preview mode (ADR 037 item 17). */
final class RetentionCommand extends Command
{
    protected $signature = 'privacy:retention {--dry-run : Count only; change nothing}';

    protected $description = 'Run the retention rules, or preview the counts with --dry-run.';

    public function handle(RunRetention $runner): int
    {
        $result = $runner->run((bool) $this->option('dry-run'));

        foreach ($result->categories as $category) {
            $this->line(sprintf('%s: %d (%s)', $category['category'], $category['count'], $category['action']));
        }

        foreach ($result->failures as $failure) {
            $this->error(sprintf('%s: FAILED (%s)', $failure['category'], $failure['error']));
        }

        return $result->failed() ? self::FAILURE : self::SUCCESS;
    }
}
