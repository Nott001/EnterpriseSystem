<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

beforeEach(function (): void {
    $this->now = new DateTimeImmutable('2026-12-01T00:00:00Z');
    $this->app->instance(Clock::class, new FrozenClock($this->now));
    $this->signInAs(['SUPER_ADMIN']);
});

it('previews counts without disposing anything', function (): void {
    DB::table('sys_idempotency_keys')->insert([
        'idem_key' => 'old', 'user_ulid' => '01JD5Z8Q3N4M6P7R8S9T0V1W2X', 'method' => 'POST', 'path' => '/x',
        'request_hash' => str_repeat('a', 64), 'response_status' => 200, 'response_body' => '{}',
        'created_at' => $this->now->modify('-2 days')->format('Y-m-d H:i:s.u'),
    ]);

    $response = $this->postJson('/api/v1/privacy/retention/dry-run')->assertOk();
    $shared = collect($response->json('data.categories'))->firstWhere('category', 'shared.idempotency_keys');

    expect($response->json('data.run_id'))->toBeString()->toHaveLength(26)
        ->and($shared)->toMatchArray(['category' => 'shared.idempotency_keys', 'action' => 'delete', 'count' => 1])
        ->and(DB::table('sys_idempotency_keys')->count())->toBe(1)
        ->and(DB::table('prv_disposal_log')->where('dry_run', true)->count())->toBeGreaterThan(0);
});

it('forbids a read-only role from running the preview', function (): void {
    $this->flushSession();
    $this->signInAs(['TEST_AUDITOR']);

    $this->postJson('/api/v1/privacy/retention/dry-run')->assertForbidden();
});

it('schedules the nightly job at 02:30 Manila without overlapping', function (): void {
    $events = array_values(array_filter(app(Schedule::class)->events(), fn ($e) => str_contains((string) $e->command, 'privacy:retention')));

    expect($events)->toHaveCount(1)
        ->and($events[0]->expression)->toBe('30 2 * * *')
        ->and($events[0]->timezone)->toBe('Asia/Manila')
        ->and($events[0]->withoutOverlapping)->toBeTrue();
});

it('runs from the console and reports success', function (): void {
    expect(Artisan::call('privacy:retention'))->toBe(0)
        ->and(Artisan::output())->toContain('shared.idempotency_keys');
});
