<?php

declare(strict_types=1);

namespace Tests\Support;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/**
 * RefreshDatabase, but schema changes run as app_migrator and grants are applied after migrating,
 * while the application under test keeps connecting as app_rw (ADR 014).
 */
trait RefreshDatabaseAsMigrator
{
    use RefreshDatabase {
        beginDatabaseTransaction as private beginAppRwTransaction;
    }

    private static bool $grantsApplied = false;

    /**
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing(): array
    {
        return [
            '--database' => 'migrator',
            '--drop-views' => false,
            // Seeders run as app_migrator (reference data such as roles and permissions).
            '--seed' => true,
            '--seeder' => DatabaseSeeder::class,
        ];
    }

    /** Grants must exist before app_rw opens the per-test transaction. */
    public function beginDatabaseTransaction()
    {
        if (! self::$grantsApplied) {
            $exit = Artisan::call('db:grants', ['--database' => TestDatabase::name()]);
            if ($exit !== 0) {
                throw new \RuntimeException('db:grants failed: '.Artisan::output());
            }
            self::$grantsApplied = true;
        }

        $this->beginAppRwTransaction();
    }
}
