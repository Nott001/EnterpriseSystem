<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\LoginAttemptRepository;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('deletes login attempts older than 90 days and old used or expired reset tokens', function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-01T00:00:00Z')));
    $user = $this->makeUser(['EMPLOYEE']);
    DB::table('iam_login_attempts')->insert([
        ['username_hash' => str_repeat('a', 64), 'ip' => '10.0.0.1', 'succeeded' => false, 'attempted_at' => '2026-09-01 23:59:59.000000'],
        ['username_hash' => str_repeat('b', 64), 'ip' => '10.0.0.1', 'succeeded' => false, 'attempted_at' => '2026-09-02 00:00:01.000000'],
    ]);
    DB::table('iam_password_resets')->insert([
        ['user_id' => $user->id, 'token_hash' => str_repeat('1', 64), 'expires_at' => '2026-11-20 00:00:00.000000', 'created_at' => '2026-11-20 00:00:00.000000', 'used_at' => null],
        ['user_id' => $user->id, 'token_hash' => str_repeat('2', 64), 'expires_at' => '2026-11-30 00:00:00.000000', 'created_at' => '2026-11-29 23:00:00.000000', 'used_at' => null],
        ['user_id' => $user->id, 'token_hash' => str_repeat('3', 64), 'expires_at' => '2026-12-01 01:00:00.000000', 'created_at' => '2026-11-20 00:00:00.000000', 'used_at' => '2026-11-20 00:10:00.000000'],
    ]);

    expect(Artisan::call('iam:purge'))->toBe(0);

    expect(DB::table('iam_login_attempts')->pluck('username_hash')->all())->toBe([str_repeat('b', 64)])
        ->and(DB::table('iam_password_resets')->pluck('token_hash')->all())->toBe([str_repeat('2', 64)]);
});

it('is scheduled daily', function (): void {
    $events = array_filter(app(Schedule::class)->events(), fn ($e) => str_contains((string) $e->command, 'iam:purge'));

    expect($events)->toHaveCount(1)->and(array_values($events)[0]->expression)->toBe('10 18 * * *');
});

it('purges old login attempts in batches until none are left', function (): void {
    $old = '2026-01-01 00:00:00.000000';
    foreach (range(1, 5) as $i) {
        DB::table('iam_login_attempts')->insert(['username_hash' => str_repeat('b', 64), 'ip' => '', 'succeeded' => 0, 'attempted_at' => $old]);
    }
    DB::table('iam_login_attempts')->insert(['username_hash' => str_repeat('b', 64), 'ip' => '', 'succeeded' => 0, 'attempted_at' => '2026-11-30 00:00:00.000000']);

    $deleted = app(LoginAttemptRepository::class)
        ->purgeOlderThan(new DateTimeImmutable('2026-09-01T00:00:00Z'), batchSize: 2);

    expect($deleted)->toBe(5)->and(DB::table('iam_login_attempts')->count())->toBe(1);
});
