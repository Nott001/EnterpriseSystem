<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Audit\Application\VerifyAuditLogRange;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Tests\Support\AuditDatabase;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;

// Rows are committed (no wrapping transaction) so the migrator connection can tamper with them.

beforeEach(function (): void {
    AuditDatabase::prepare();
    $clock = new FrozenClock(new DateTimeImmutable('2026-11-20T08:00:00Z'));
    app()->instance(Clock::class, $clock);
    foreach (['day1a', 'day1b', 'day1c'] as $name) {
        app(AuditLogger::class)->record('test.'.$name, after: ['note' => $name]);
    }
    $clock->advance('+1 day');
    foreach (['day2a', 'day2b'] as $name) {
        app(AuditLogger::class)->record('test.'.$name, after: ['note' => $name]);
    }
    app()->forgetScopedInstances();
    $this->day1 = [new DateTimeImmutable('2026-11-20T00:00:00Z'), new DateTimeImmutable('2026-11-21T00:00:00Z')];
    $this->day2 = [new DateTimeImmutable('2026-11-21T00:00:00Z'), new DateTimeImmutable('2026-11-22T00:00:00Z')];
});

afterEach(fn () => AuditDatabase::reset());

it('verify detects a row whose changes were altered in the database', function (): void {
    DB::connection('migrator')->table('aud_logs')->where('id', 2)->update(['changes' => '{"after": {"note": "edited"}, "before": {}}']);
    $ulid = DB::table('aud_logs')->where('id', 2)->value('ulid');
    Log::spy();

    $result = app(VerifyAuditLogRange::class)(...$this->day1);

    expect($result->ok)->toBeFalse()->and($result->brokenAtUlid)->toBe($ulid)->and($result->rowsChecked)->toBe(2);
    $row = DB::table('aud_logs')->orderByDesc('id')->first();
    expect($row->action)->toBe('audit.verified')->and($row->outcome)->toBe('failed')
        ->and(json_decode($row->changes, true)['after']['first_invalid_id'])->toBe($ulid);
    Log::shouldHaveReceived('alert')->once()->withArgs(fn (string $m, array $c): bool => $c['security_alert'] === 'AUDIT_CHAIN_INVALID');
});

it('verify over a range checks only rows in range and links to the row before', function (): void {
    expect(app(VerifyAuditLogRange::class)(...$this->day2))->ok->toBeTrue()->rowsChecked->toBe(2);

    // The last day-1 row's stored hash no longer matches what the first day-2 row links to.
    DB::connection('migrator')->table('aud_logs')->where('id', 3)->update(['hash' => str_repeat('a', 64)]);
    $first = DB::table('aud_logs')->where('id', 4)->value('ulid');

    $result = app(VerifyAuditLogRange::class)(...$this->day2);

    expect($result->ok)->toBeFalse()->and($result->brokenAtUlid)->toBe($first)->and($result->rowsChecked)->toBe(1);
});

it('detects a missing first row and a missing tail', function (): void {
    DB::connection('migrator')->table('aud_logs')->where('id', 1)->delete();
    expect(app(VerifyAuditLogRange::class)(...$this->day1))->ok->toBeFalse();

    AuditDatabase::reset();
    app(AuditLogger::class)->record('test.only');
    app()->forgetScopedInstances();
    app(AuditLogger::class)->record('test.tail');
    app()->forgetScopedInstances();
    DB::connection('migrator')->table('aud_logs')->orderByDesc('id')->limit(1)->delete();

    expect(app(VerifyAuditLogRange::class)(...$this->day2))->ok->toBeFalse();
});
