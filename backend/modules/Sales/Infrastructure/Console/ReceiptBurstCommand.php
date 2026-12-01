<?php

declare(strict_types=1);

namespace Modules\Sales\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Sales\Infrastructure\Persistence\ReceiptCounter;
use Modules\Shared\Application\TransactionManager;

/** Testing only (registered when APP_ENV=testing): takes receipt numbers fast, one transaction each, and prints them. */
final class ReceiptBurstCommand extends Command
{
    protected $signature = 'pos:test-receipts
        {terminal : Terminal ULID}
        {count : Numbers to take}
        {--start-at= : Unix time (seconds, may be fractional) to wait for before starting}';

    protected $description = 'Take a burst of receipt numbers (testing only).';

    protected $hidden = true;

    public function handle(ReceiptCounter $counter, TransactionManager $transactions): int
    {
        $wait = (float) $this->option('start-at') - microtime(true);
        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }
        $terminal = $this->argument('terminal');
        if (! is_string($terminal)) {
            return self::INVALID;
        }
        for ($i = 0, $count = max(0, (int) $this->argument('count')); $i < $count; $i++) {
            $this->line((string) $transactions->run(fn (): int => $counter->next($terminal)));
        }

        return self::SUCCESS;
    }
}
