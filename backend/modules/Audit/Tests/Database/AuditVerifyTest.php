<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Tests\Support\AuditDatabase;

pest()->group('control:LOG-02');

// Rows are committed (no wrapping transaction) so the migrator connection can tamper with them.

beforeEach(function (): void {
    AuditDatabase::prepare();
    for ($i = 1; $i <= 5; $i++) {
        app(AuditLogger::class)->record('test.verify', reason: "Synthetic event {$i}.");
    }
});

afterEach(fn () => AuditDatabase::reset());

it('passes an intact chain and records the verification', function (): void {
    expect(Artisan::call('audit:verify'))->toBe(0)
        ->and(trim(Artisan::output()))->toBe('Audit chain OK (5 rows)');

    $last = DB::table('aud_logs')->orderByDesc('id')->first();
    expect($last->action)->toBe('audit.verified')->and($last->outcome)->toBe('success');
});

it('names the row whose content was changed', function (): void {
    DB::connection('migrator')->table('aud_logs')->where('id', 3)->update(['reason' => 'Tampered.']);
    $ulid = DB::table('aud_logs')->where('id', 3)->value('ulid');

    expect(Artisan::call('audit:verify'))->toBe(1)
        ->and(trim(Artisan::output()))->toBe("Audit chain broken at row 3 ({$ulid}): HASH_MISMATCH");

    $last = DB::table('aud_logs')->orderByDesc('id')->first();
    expect($last->action)->toBe('audit.verified')
        ->and($last->outcome)->toBe('failed')
        ->and($last->reason)->toBe('HASH_MISMATCH');
});

it('names the row after a deleted one', function (): void {
    DB::connection('migrator')->table('aud_logs')->where('id', 4)->delete();
    $ulid = DB::table('aud_logs')->where('id', 5)->value('ulid');

    expect(Artisan::call('audit:verify'))->toBe(1)
        ->and(trim(Artisan::output()))->toBe("Audit chain broken at row 5 ({$ulid}): PREV_HASH_MISMATCH");
});

it('reports a deleted last row as a head mismatch', function (): void {
    DB::connection('migrator')->table('aud_logs')->where('id', 5)->delete();

    expect(Artisan::call('audit:verify'))->toBe(1)
        ->and(trim(Artisan::output()))->toBe('Audit chain broken at row 5 (missing): HEAD_MISMATCH');
});

it('raises the security alert when the chain is broken (LOG-05)', function (): void {
    DB::connection('migrator')->table('aud_logs')->where('id', 3)->update(['reason' => 'Tampered.']);
    Log::shouldReceive('alert')->once()
        ->withArgs(fn (string $m, array $c): bool => $c['security_alert'] === 'AUDIT_CHAIN_INVALID');

    expect(Artisan::call('audit:verify'))->toBe(1);
});
