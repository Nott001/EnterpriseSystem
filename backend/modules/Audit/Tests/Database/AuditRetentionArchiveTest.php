<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Privacy\AuditArchiveHandler;
use Modules\Audit\Tests\Support\AuditDatabase;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;

// Rows are committed (no wrapping transaction) so the retention connection can delete them.

beforeEach(function (): void {
    AuditDatabase::prepare();
    Storage::fake('backups');
    $clock = new FrozenClock(new DateTimeImmutable('2025-10-01T00:00:00Z'));
    app()->instance(Clock::class, $clock);
    app()->forgetScopedInstances();

    foreach (['old-a', 'old-b'] as $name) {
        app(AuditLogger::class)->record('test.'.str_replace('-', '_', $name), reason: $name);
    }
    $clock->advance('+395 days');
    app()->forgetScopedInstances();
    foreach (['new-a', 'new-b'] as $name) {
        app(AuditLogger::class)->record('test.'.str_replace('-', '_', $name), reason: $name);
    }
    app()->forgetScopedInstances();
});

afterEach(function (): void {
    app()->forgetScopedInstances();
    AuditDatabase::reset();
});

it('archives rows older than the rule and deletes them through the retention connection', function (): void {
    $clock = app(Clock::class);
    $oldIds = DB::table('aud_logs')->whereIn('reason', ['old-a', 'old-b'])->pluck('id')->all();

    $result = app(AuditArchiveHandler::class)->dispose(365, HeldSubjects::none(), $clock->now(), 500);

    expect($result->count)->toBe(2)->and($result->action)->toBe('archive')
        ->and(DB::table('aud_logs')->whereIn('id', $oldIds)->count())->toBe(0)
        ->and(DB::table('aud_logs')->whereIn('reason', ['new-a', 'new-b'])->count())->toBe(2);

    $entry = DB::table('aud_logs')->where('action', 'audit.retention_archived')->first();
    expect($entry)->not->toBeNull();
    $manifest = json_decode((string) $entry->changes, true)['after'];
    expect($manifest['first_id'])->toBe($oldIds[0])
        ->and($manifest['last_id'])->toBe($oldIds[1])
        ->and($manifest['row_count'])->toBe(2);

    $gz = (string) Storage::disk('backups')->get($manifest['file']);
    $lines = array_values(array_filter(explode("\n", (string) gzdecode($gz))));
    expect($lines)->toHaveCount(2)
        ->and(hash('sha256', $gz))->toBe($manifest['sha256']);

    $stored = json_decode((string) Storage::disk('backups')->get($manifest['manifest_file']), true);
    expect($stored)->toEqual($manifest);

    expect(Artisan::call('audit:verify'))->toBe(0);
});

it('aborts without writing or deleting when the chain is broken inside the archive range', function (): void {
    $second = DB::table('aud_logs')->where('reason', 'old-b')->first();
    DB::connection('migrator')->table('aud_logs')->where('id', $second->id)->update(['reason' => 'Tampered.']);

    expect(fn () => app(AuditArchiveHandler::class)->dispose(365, HeldSubjects::none(), app(Clock::class)->now(), 500))
        ->toThrow(RuntimeException::class, 'AUDIT_ARCHIVE_CHAIN_BROKEN');

    expect(Storage::disk('backups')->allFiles())->toBe([])
        ->and(DB::table('aud_logs')->count())->toBe(4);
});

it('still fails verify when a remaining row is tampered after archiving', function (): void {
    app(AuditArchiveHandler::class)->dispose(365, HeldSubjects::none(), app(Clock::class)->now(), 500);
    audit_archive_tamper('new-a');

    expect(Artisan::call('audit:verify'))->toBe(1);
});

it('does not let app_rw delete audit rows', function (): void {
    expect(fn () => DB::table('aud_logs')->delete())->toThrow(QueryException::class);
});

function audit_archive_tamper(string $reason): void
{
    DB::connection('migrator')->table('aud_logs')->where('reason', $reason)->update(['reason' => 'Tampered.']);
}
