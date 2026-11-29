<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\TestDatabase;

/*
| Review Focus 1: two requests with the same Idempotency-Key arriving at the same time (a double-tapped
| button) run the handler exactly once. Each request runs in its own PHP process against the shared test
| schema; the handler counts executions in the database cache store, which both processes see.
*/

beforeEach(function (): void {
    expect(Artisan::call('migrate', ['--database' => 'migrator', '--force' => true]))->toBe(0);
    expect(Artisan::call('db:grants', ['--database' => TestDatabase::name()]))->toBe(0);

    $this->idemKey = (string) Str::uuid();
    $this->cleanUp = function (): void {
        DB::table('sys_idempotency_keys')->where('idem_key', $this->idemKey)->delete();
        Cache::store('database')->forget('test:idempotent:count');
    };
    ($this->cleanUp)();
});

afterEach(function (): void {
    ($this->cleanUp)();
});

it('runs the handler once when the same key arrives twice at the same time', function (): void {
    $env = [
        'APP_ENV' => 'testing',
        'ERP_TEST_DB' => TestDatabase::name(),
        'DB_DATABASE' => TestDatabase::name(),
        'CACHE_STORE' => 'database',
        'LOG_CHANNEL' => 'null',
    ];
    $command = ['php', 'artisan', 'test:fire-idempotent', $this->idemKey, '--hold-ms=1500'];

    /** @var list<Process> $processes */
    $processes = [new Process($command, base_path(), $env, null, 60), new Process($command, base_path(), $env, null, 60)];
    foreach ($processes as $process) {
        $process->start();
    }

    $results = [];
    foreach ($processes as $process) {
        $process->wait();
        expect($process->getExitCode())->toBe(0, $process->getErrorOutput());
        $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));
        $results[] = json_decode((string) end($lines), true, 512, JSON_THROW_ON_ERROR);
    }

    usort($results, fn (array $a, array $b): int => [$a['status'], $a['replayed']] <=> [$b['status'], $b['replayed']]);

    expect(Cache::store('database')->get('test:idempotent:count'))->toBe(1)
        ->and($results[0])->toMatchArray(['status' => 201, 'replayed' => false, 'body' => ['count' => 1]]);

    $second = $results[1];
    $secondIsSafe = ($second['status'] === 409 && $second['body']['code'] === 'IDEMPOTENCY_IN_PROGRESS')
        || ($second['status'] === 201 && $second['replayed'] === true && $second['body'] === ['count' => 1]);
    expect($secondIsSafe)->toBeTrue(json_encode($second, JSON_THROW_ON_ERROR));

    $rows = DB::table('sys_idempotency_keys')->where('idem_key', $this->idemKey)->get();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->response_status)->toBe(201);
});
