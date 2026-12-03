<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Privacy\IdempotencyKeyRetentionHandler;

/** Purges idempotency keys through the retention rule (02 §5, ADR 037 item 13). Scheduled nightly. */
final class PurgeIdempotencyKeys extends Command
{
    protected $signature = 'idempotency:purge';

    protected $description = 'Delete idempotency keys past their retention window.';

    public function handle(IdempotencyKeyRetentionHandler $handler, RetentionRules $rules, Clock $clock): int
    {
        $rule = $rules->active($handler->category());
        $days = $rule === null ? 1 : $rule->retainDays;

        $deleted = $handler->dispose($days, HeldSubjects::none(), $clock->now(), 500)->count;
        $this->info("Deleted {$deleted} expired idempotency keys.");

        return self::SUCCESS;
    }
}
