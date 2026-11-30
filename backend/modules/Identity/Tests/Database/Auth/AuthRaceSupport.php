<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Database\Auth;

use Illuminate\Support\Facades\DB;
use Modules\Audit\Tests\Support\AuditDatabase;
use Symfony\Component\Process\Process;
use Tests\Support\TestDatabase;

/** Runs the testing-only identity:test-* commands in two processes that start at the same instant. */
final class AuthRaceSupport
{
    public const NOW = '2026-12-01T00:00:00Z';

    public static function prepare(): void
    {
        AuditDatabase::prepare();
        self::clean();
    }

    public static function clean(): void
    {
        $migrator = DB::connection('migrator');
        foreach (['iam_recovery_codes', 'iam_mfa', 'iam_password_resets', 'iam_login_attempts', 'iam_user_roles', 'iam_users'] as $table) {
            $migrator->table($table)->delete();
        }
        AuditDatabase::reset();
    }

    /**
     * @param  list<string>  $arguments  command name and arguments, without --start-at and --now
     * @return list<array{exit: int, out: string, err: string}>
     */
    public static function runTwice(array $arguments): array
    {
        $env = [
            'APP_ENV' => 'testing',
            'ERP_TEST_DB' => TestDatabase::name(),
            'DB_DATABASE' => TestDatabase::name(),
            'SESSION_DRIVER' => 'array',
            'CACHE_STORE' => 'array',
            'MAIL_MAILER' => 'array',
            'BLIND_INDEX_KEY' => (string) getenv('BLIND_INDEX_KEY'),
        ];
        $startAt = sprintf('%.6F', microtime(true) + 3);
        $make = fn (): Process => new Process(
            ['php', 'artisan', ...$arguments, '--start-at='.$startAt, '--now='.self::NOW], base_path(), $env, timeout: 120,
        );
        $a = $make();
        $b = $make();
        $a->start();
        $b->start();
        $a->wait();
        $b->wait();

        return array_map(fn (Process $p) => ['exit' => (int) $p->getExitCode(), 'out' => trim($p->getOutput()), 'err' => $p->getErrorOutput()], [$a, $b]);
    }
}
