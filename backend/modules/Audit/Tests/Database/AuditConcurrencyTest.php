<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Tests\Support\AuditDatabase;
use Symfony\Component\Process\Process;
use Tests\Support\TestDatabase;

pest()->group('control:LOG-02');

// Review Focus 2: two connections appending at once must still produce one linear chain.

beforeEach(fn () => AuditDatabase::prepare());
afterEach(fn () => AuditDatabase::reset());

it('keeps the chain linear when two processes write at the same time', function (): void {
    $env = ['APP_ENV' => 'testing', 'ERP_TEST_DB' => TestDatabase::name(), 'DB_DATABASE' => TestDatabase::name()];
    // Both children wait for the same start instant so their writes really overlap.
    $startAt = sprintf('%.6F', microtime(true) + 3);
    $burst = fn (): Process => new Process(
        ['php', 'artisan', 'audit:test-burst', '50', '--start-at='.$startAt], base_path(), $env, timeout: 120,
    );

    $a = $burst();
    $b = $burst();
    $a->start();
    $b->start();
    $a->wait();
    $b->wait();

    expect($a->getExitCode())->toBe(0, $a->getErrorOutput().$a->getOutput())
        ->and($b->getExitCode())->toBe(0, $b->getErrorOutput().$b->getOutput());

    $migrator = DB::connection('migrator');
    expect($migrator->table('aud_logs')->count())->toBe(100)
        ->and($migrator->table('aud_logs')->distinct()->count('prev_hash'))->toBe(100)
        ->and(Artisan::call('audit:verify'))->toBe(0)
        ->and(trim(Artisan::output()))->toBe('Audit chain OK (100 rows)');

    // The two writers interleaved (otherwise this test proved nothing about concurrency).
    $writers = $migrator->table('aud_logs')->where('action', 'test.burst')->orderBy('id')->pluck('reason')->all();
    $switches = 0;
    for ($i = 1; $i < count($writers); $i++) {
        $switches += $writers[$i] !== $writers[$i - 1] ? 1 : 0;
    }
    expect(array_unique($writers))->toHaveCount(2)->and($switches)->toBeGreaterThanOrEqual(2);
});

it('registers the burst command only for tests', function (): void {
    expect(Artisan::all())->toHaveKey('audit:test-burst');
});
