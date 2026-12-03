<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Privacy\Application\Registry\PrivacyParticipants;
use Modules\Privacy\Application\Retention\RunRetention;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionHandler;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;

pest()->group('control:DATA-05');

beforeEach(function (): void {
    $this->now = new DateTimeImmutable('2026-12-01T00:00:00Z');
    $this->app->instance(Clock::class, new FrozenClock($this->now));
});

function idempotencyKey(string $key, DateTimeImmutable $createdAt): void
{
    DB::table('sys_idempotency_keys')->insert([
        'idem_key' => $key,
        'user_ulid' => '01JD5Z8Q3N4M6P7R8S9T0V1W2X',
        'method' => 'POST',
        'path' => '/api/v1/_test',
        'request_hash' => str_repeat('a', 64),
        'response_status' => 201,
        'response_body' => '{}',
        'created_at' => $createdAt->format('Y-m-d H:i:s.u'),
    ]);
}

it('previews the exact counts the real run will dispose of, then is idempotent', function (): void {
    idempotencyKey('old-a', $this->now->modify('-2 days'));
    idempotencyKey('old-b', $this->now->modify('-25 hours'));
    idempotencyKey('new', $this->now->modify('-1 hour'));

    $dry = app(RunRetention::class)->run(true);
    $dryShared = collect($dry->categories)->firstWhere('category', 'shared.idempotency_keys');
    expect($dryShared['count'])->toBe(2)
        ->and(DB::table('sys_idempotency_keys')->count())->toBe(3);

    $real = app(RunRetention::class)->run();
    $realShared = collect($real->categories)->firstWhere('category', 'shared.idempotency_keys');
    expect($realShared['count'])->toBe($dryShared['count'])
        ->and(DB::table('sys_idempotency_keys')->pluck('idem_key')->all())->toBe(['new']);

    $again = app(RunRetention::class)->run();
    $againShared = collect($again->categories)->firstWhere('category', 'shared.idempotency_keys');
    expect($againShared['count'])->toBe(0);
});

it('writes one disposal log row per category and run, with no free text', function (): void {
    idempotencyKey('old', $this->now->modify('-2 days'));

    $result = app(RunRetention::class)->run();

    $rows = DB::table('prv_disposal_log')->where('run_ulid', $result->runUlid)->get();
    expect($rows)->not->toBeEmpty();
    $shared = $rows->firstWhere('category', 'shared.idempotency_keys');
    expect((int) $shared->rule_version)->toBe(1)
        ->and($shared->action)->toBe('delete')
        ->and((int) $shared->record_count)->toBe(1)
        ->and((bool) $shared->dry_run)->toBeFalse();
    expect(array_keys((array) $shared))->toBe([
        'id', 'run_ulid', 'category', 'rule_version', 'action', 'record_count', 'dry_run', 'occurred_at',
    ]);
});

it('logs a failed category and keeps disposing the others', function (): void {
    idempotencyKey('old', $this->now->modify('-2 days'));
    DB::table('prv_retention_rules')->insert([
        'category' => 'test.fail', 'retain_days' => 1, 'action' => 'delete', 'basis_note' => 'Synthetic failure',
        'version' => 1, 'active' => true, 'updated_by' => '01JD5Z8Q3N4M6P7R8S9T0V1W2X',
        'updated_at' => $this->now->format('Y-m-d H:i:s.u'),
    ]);
    $this->app->singleton(FailingRetentionHandler::class);
    $this->app->tag([FailingRetentionHandler::class], 'privacy.retention_handlers');
    $this->app->forgetInstance(PrivacyParticipants::class);

    Log::spy();
    $result = app(RunRetention::class)->run();

    expect($result->failed())->toBeTrue()
        ->and(DB::table('sys_idempotency_keys')->count())->toBe(0);
    Log::shouldHaveReceived('alert')->withArgs(fn ($message) => $message === 'RETENTION_FAILED')->once();
});

final class FailingRetentionHandler implements RetentionHandler
{
    public function category(): string
    {
        return 'test.fail';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        throw new RuntimeException('nope');
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        throw new RuntimeException('nope');
    }
}
