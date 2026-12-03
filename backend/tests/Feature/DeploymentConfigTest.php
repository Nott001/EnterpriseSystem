<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

// Spec 13: configuration the deployed environment relies on.

it('schedules the audit verification and the daily export', function (string $command): void {
    $commands = array_map(fn ($e): string => (string) $e->command, app(Schedule::class)->events());

    expect(array_filter($commands, fn (string $c): bool => str_contains($c, $command)))->toHaveCount(1);
})->with(['audit:verify', 'audit:export', 'idempotency:purge', 'iam:purge']);

it('keeps the backups disk separate from application files', function (): void {
    $disk = (array) config('filesystems.disks.backups');

    expect($disk['driver'])->toBe('s3')->and($disk['visibility'])->toBe('private')->and($disk['throw'])->toBeTrue();
    expect($disk)->toHaveKey('bucket')->and(Storage::disk('backups'))->not->toBeNull();
});

/** @param list<string> $args */
function artisanAs(string $environment, array $args, array $env = []): Process
{
    $process = new Process(['php', 'artisan', ...$args], base_path(), ['APP_ENV' => $environment, ...$env]);
    $process->run();

    return $process;
}

it('has no test-only commands or routes outside testing', function (string $environment): void {
    $list = artisanAs($environment, ['list', '--raw']);
    expect($list->getExitCode())->toBe(0)
        ->and($list->getOutput())->toContain('audit:export')
        ->not->toContain('audit:test-burst')->not->toContain('identity:test-');

    $routes = artisanAs($environment, ['route:list', '--json']);
    expect($routes->getExitCode())->toBe(0)->and($routes->getOutput())->not->toContain('_test');
})->with(['staging', 'production']);

it('writes logs to the file named by LOG_STREAM', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'log');
    $process = new Process(['php', '-r', '
        require "vendor/autoload.php"; $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        Illuminate\Support\Facades\Log::alert("probe", ["security_alert" => "X"]);
    '], base_path(), ['APP_ENV' => 'staging', 'LOG_STREAM' => $file]);
    $process->run();

    expect(json_decode((string) file_get_contents($file), true)['context']['security_alert'])->toBe('X');
    unlink($file);
});
