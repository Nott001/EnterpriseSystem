<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Modules\Shared\Infrastructure\Idempotency\IdempotencyStore;

/** Deletes idempotency keys older than 24 hours (02 §5). Scheduled nightly in routes/console.php. */
final class PurgeIdempotencyKeys extends Command
{
    protected $signature = 'idempotency:purge';

    protected $description = 'Delete idempotency keys older than 24 hours.';

    public function handle(IdempotencyStore $store): int
    {
        $deleted = $store->purgeExpired();
        $this->info("Deleted {$deleted} expired idempotency keys.");

        return self::SUCCESS;
    }
}
