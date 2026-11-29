<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Applies infra/db/grants.sql to a schema as the MySQL admin user (local and CI only, ADR 014). */
final class ApplyDbGrants extends Command
{
    protected $signature = 'db:grants {--database= : Target schema, e.g. erp_dev or erp_test}';

    protected $description = 'Apply infra/db/grants.sql to a schema (local and CI only).';

    public function handle(): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('db:grants is for local and CI environments only.');

            return self::FAILURE;
        }

        $schema = (string) $this->option('database');
        if (preg_match('/^erp_[a-z0-9_]+$/', $schema) !== 1) {
            $this->error('Pass --database=<schema> with a name like erp_dev or erp_test.');

            return self::FAILURE;
        }

        $file = base_path('../infra/db/grants.sql');
        $sql = file_get_contents($file);
        if ($sql === false) {
            $this->error("Cannot read {$file}.");

            return self::FAILURE;
        }

        config(['database.connections.db_admin' => array_merge(
            (array) config('database.connections.migrator'),
            [
                'username' => config('database.admin.username'),
                'password' => config('database.admin.password'),
                'database' => $schema,
            ],
        )]);
        $admin = DB::connection('db_admin');

        $statements = 0;
        foreach (self::statements(str_replace('{{DB}}', $schema, $sql)) as $statement) {
            // VAL-02 reviewed: statements come only from the version-controlled grants.sql, with the schema
            // name validated above; GRANT cannot use bound parameters.
            $admin->unprepared($statement); // @phpstan-ignore argument.type
            $statements++;
        }
        DB::purge('db_admin');

        $this->info("Applied {$statements} grant statements to {$schema}.");

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private static function statements(string $sql): array
    {
        $withoutComments = (string) preg_replace('/^\s*--.*$/m', '', $sql);

        return array_values(array_filter(
            array_map('trim', explode(';', $withoutComments)),
            static fn (string $s): bool => $s !== '',
        ));
    }
}
