<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Audit\Application\AuditLogStore;
use Modules\Audit\Domain\AuditChain;
use Modules\Audit\Tests\Support\AuditDatabase;
use Symfony\Component\Uid\Ulid;

// LOG-02: the daily audit export to the backups bucket.

function archiveRow(string $at, string $reason): void
{
    app(AuditLogStore::class)->append([
        'ulid' => (string) new Ulid, 'occurred_at' => new DateTimeImmutable($at, new DateTimeZone('UTC')),
        'actor_user_ulid' => null, 'actor_role' => null, 'action' => 'test.archive', 'subject_type' => null,
        'subject_ulid' => null, 'outcome' => 'success', 'ip' => null, 'user_agent' => null, 'terminal_ulid' => null,
        'trace_id' => null, 'reason' => $reason, 'changes' => ['after' => ['b' => 1, 'a' => 'ñ']],
    ]);
}

beforeEach(function (): void {
    AuditDatabase::prepare();
    Storage::fake('backups');
    archiveRow('2026-11-29 23:59:59.999999', 'Before.');
    archiveRow('2026-11-30 00:00:00', 'First.');
    archiveRow('2026-11-30 23:59:59.999999', 'Last.');
    archiveRow('2026-12-01 00:00:00', 'After.');
});

afterEach(fn () => AuditDatabase::reset());

it('exports one UTC day whose hashes can be recomputed from the file alone', function (): void {
    expect(Artisan::call('audit:export', ['--date' => '2026-11-30']))->toBe(0);

    $gz = Storage::disk('backups')->get('audit/2026/11/30.jsonl.gz');
    $lines = explode("\n", trim((string) gzdecode($gz)));
    expect($lines)->toHaveCount(2);

    $rows = array_map(fn (string $l): array => json_decode($l, true, 512, JSON_THROW_ON_ERROR), $lines);
    expect(array_column($rows, 'reason'))->toBe(['First.', 'Last.']);
    foreach ($rows as $row) {
        expect(AuditChain::hash($row['prev_hash'], $row))->toBe($row['hash']);
    }

    $manifest = json_decode(Storage::disk('backups')->get('audit/2026/11/30.manifest.json'), true);
    expect($manifest)->toBe([
        'date' => '2026-11-30', 'rows' => 2, 'first_prev_hash' => $rows[0]['prev_hash'],
        'last_hash' => $rows[1]['hash'], 'sha256' => hash('sha256', $gz),
    ]);
    expect(DB::table('aud_logs')->orderByDesc('id')->value('action'))->toBe('audit.archived');
});

it('writes the same bytes when the day is exported again', function (): void {
    Artisan::call('audit:export', ['--date' => '2026-11-30']);
    $first = Storage::disk('backups')->get('audit/2026/11/30.jsonl.gz');
    Artisan::call('audit:export', ['--date' => '2026-11-30']);

    expect(Storage::disk('backups')->get('audit/2026/11/30.jsonl.gz'))->toBe($first);
});

it('writes an empty file and manifest for a day without rows', function (): void {
    expect(Artisan::call('audit:export', ['--date' => '2026-11-01']))->toBe(0);

    expect(gzdecode(Storage::disk('backups')->get('audit/2026/11/01.jsonl.gz')))->toBe('');
    expect(json_decode(Storage::disk('backups')->get('audit/2026/11/01.manifest.json'), true)['rows'])->toBe(0);
});

it('rejects a malformed or unfinished day', function (string $date): void {
    expect(Artisan::call('audit:export', ['--date' => $date]))->toBe(1);
    expect(Storage::disk('backups')->allFiles())->toBe([]);
})->with(['2026-13-01', 'yesterday', '../../x', fn () => gmdate('Y-m-d')]);

it('raises an alert and fails when the upload fails', function (): void {
    Storage::shouldReceive('disk')->with('backups')->andThrow(new RuntimeException('S3 is unavailable.'));
    Log::shouldReceive('alert')->once()
        ->withArgs(fn (string $m, array $c): bool => $c['security_alert'] === 'AUDIT_EXPORT_FAILED');
    Log::shouldReceive('error')->zeroOrMoreTimes();

    expect(Artisan::call('audit:export', ['--date' => '2026-11-30']))->toBe(1);
});
