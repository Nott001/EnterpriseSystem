<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;

function insertIdempotencyRow(string $key, DateTimeImmutable $createdAt): void
{
    DB::table('sys_idempotency_keys')->insert([
        'idem_key' => $key,
        'user_ulid' => '01JD5Z8Q3N4M6P7R8S9T0V1W2X',
        'method' => 'POST',
        'path' => '/api/v1/_test/idempotent',
        'request_hash' => str_repeat('a', 64),
        'response_status' => 201,
        'response_body' => '{"count":1}',
        'created_at' => $createdAt->format('Y-m-d H:i:s.u'),
    ]);
}

it('deletes rows older than 24 hours and keeps newer ones', function (): void {
    $now = new DateTimeImmutable('2026-11-30 12:00:00', new DateTimeZone('UTC'));
    $this->app->instance(Clock::class, new FrozenClock($now));

    insertIdempotencyRow('old-25h', $now->modify('-25 hours'));
    insertIdempotencyRow('new-23h', $now->modify('-23 hours'));

    expect(Artisan::call('idempotency:purge'))->toBe(0)
        ->and(Artisan::output())->toContain('1');

    expect(DB::table('sys_idempotency_keys')->pluck('idem_key')->all())->toBe(['new-23h']);
});

it('is scheduled daily', function (): void {
    Artisan::call('schedule:list');

    expect(Artisan::output())->toContain('idempotency:purge')->toMatch('/\b0\s+18 \* \* \*\s+php artisan idempotency:purge/');
});
