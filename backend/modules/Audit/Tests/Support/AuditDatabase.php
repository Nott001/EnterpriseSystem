<?php

declare(strict_types=1);

namespace Modules\Audit\Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestDatabase;

/**
 * Schema set-up and clean-up for audit tests that run without a wrapping transaction
 * (rows must be committed so the migrator connection or child processes can see them).
 */
final class AuditDatabase
{
    public static function prepare(): void
    {
        self::call('migrate', ['--database' => 'migrator', '--force' => true]);
        self::call('db:grants', ['--database' => TestDatabase::name()]);
        self::reset();
    }

    /** Empties the chain and puts the head back to genesis (as app_migrator; app_rw cannot). */
    public static function reset(): void
    {
        $migrator = DB::connection('migrator');
        $migrator->statement('TRUNCATE TABLE aud_logs');
        $migrator->table('aud_chain_head')->where('id', 1)->update(['last_log_id' => 0, 'last_hash' => str_repeat('0', 64)]);
    }

    /** @param array<string, mixed> $parameters */
    private static function call(string $command, array $parameters): void
    {
        $exit = Artisan::call($command, $parameters);
        if ($exit !== 0) {
            throw new \RuntimeException("{$command} failed: ".Artisan::output());
        }
    }
}
