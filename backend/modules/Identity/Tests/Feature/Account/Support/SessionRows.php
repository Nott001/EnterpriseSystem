<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature\Account\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Shared\Domain\Clock;
use Tests\TestCase;

/** Rows in the framework `sessions` table for tests that run with SESSION_DRIVER=database. */
final class SessionRows
{
    /** Inserts a signed-in session for the user and returns its (40-character) ID. */
    public static function signedIn(UserRecord $user, string $ip = '192.0.2.10', string $userAgent = 'Firefox', ?int $lastActivity = null): string
    {
        $id = Str::random(40);
        $now = app(Clock::class)->now()->getTimestamp();
        $payload = [
            '_token' => Str::random(40),
            app('auth')->guard('web')->getName() => $user->id,
            SessionKeys::STAGE => SessionStage::Complete->value,
            SessionKeys::STARTED_AT => $now,
            SessionKeys::LAST_ACTIVITY_AT => $now,
        ];
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'payload' => base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)),
            'last_activity' => $lastActivity ?? $now,
        ]);

        return $id;
    }

    /** @return list<string> */
    public static function idsOf(UserRecord $user): array
    {
        /** @var list<string> */
        return DB::table('sessions')->where('user_id', $user->id)->orderBy('id')->pluck('id')->all();
    }

    /** Sends the next request with only this session cookie, as a browser holding it would. */
    public static function asCookie(TestCase $test, string $sessionId): TestCase
    {
        app('auth')->forgetGuards();
        app('session.store')->flush();

        return $test->withCredentials()->withCookie((string) config('session.cookie'), $sessionId);
    }
}
