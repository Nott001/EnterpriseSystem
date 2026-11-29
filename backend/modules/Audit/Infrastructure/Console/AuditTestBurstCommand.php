<?php

declare(strict_types=1);

namespace Modules\Audit\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Audit\Contracts\AuditLogger;

/** Testing only (registered when APP_ENV=testing): writes many audit rows fast, for the concurrency test. */
final class AuditTestBurstCommand extends Command
{
    protected $signature = 'audit:test-burst
        {count : Number of rows to write}
        {--start-at= : Unix time (seconds, may be fractional) to wait for before writing}';

    protected $description = 'Write a burst of synthetic audit rows (testing only).';

    protected $hidden = true;

    public function handle(AuditLogger $audit): int
    {
        $startAt = (float) $this->option('start-at');
        $wait = $startAt - microtime(true);
        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }

        $writer = 'Burst from process '.getmypid().'.';
        $count = max(0, (int) $this->argument('count'));
        for ($i = 0; $i < $count; $i++) {
            $audit->record('test.burst', reason: $writer);
        }

        return self::SUCCESS;
    }
}
