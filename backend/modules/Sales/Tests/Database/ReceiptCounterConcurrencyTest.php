<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\TestDatabase;

// Spec 09 §4 / plan Task 6: 20 processes taking receipt numbers for one terminal at the same instant get every
// number exactly once, with no gaps.

const RECEIPT_RACE_TERMINAL = '01KBRACE0000000000000000T1';

beforeEach(function (): void {
    expect(Artisan::call('migrate', ['--database' => 'migrator', '--force' => true]))->toBe(0)
        ->and(Artisan::call('db:grants', ['--database' => TestDatabase::name()]))->toBe(0);
    DB::connection('migrator')->table('pos_receipt_counters')->where('terminal_ulid', RECEIPT_RACE_TERMINAL)->delete();
});

afterEach(fn () => DB::connection('migrator')->table('pos_receipt_counters')->where('terminal_ulid', RECEIPT_RACE_TERMINAL)->delete());

it('hands out continuous receipt numbers to 20 concurrent writers', function (): void {
    $env = ['APP_ENV' => 'testing', 'ERP_TEST_DB' => TestDatabase::name(), 'DB_DATABASE' => TestDatabase::name()];
    $startAt = sprintf('%.6F', microtime(true) + 4);
    $processes = [];
    foreach (range(1, 20) as $n) {
        $processes[] = $process = new Process(['php', 'artisan', 'pos:test-receipts', RECEIPT_RACE_TERMINAL, '5', '--start-at='.$startAt], base_path(), $env, timeout: 120);
        $process->start();
    }

    $numbers = [];
    foreach ($processes as $process) {
        $process->wait();
        expect($process->getExitCode())->toBe(0, $process->getErrorOutput().$process->getOutput());
        $numbers = [...$numbers, ...array_map('intval', array_filter(explode("\n", trim($process->getOutput()))))];
    }
    sort($numbers);

    expect($numbers)->toBe(range(1, 100))
        ->and((int) DB::connection('migrator')->table('pos_receipt_counters')->where('terminal_ulid', RECEIPT_RACE_TERMINAL)->value('last_seq'))->toBe(100);
});
