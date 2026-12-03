<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Domain\Clock;

/**
 * "Remember this device" for the MFA step (ADR 040 item 2). The browser holds a random token in an HttpOnly
 * cookie; only its SHA-256 is stored. A trusted device skips the code step only, never the password.
 */
final readonly class TrustedDeviceRepository
{
    public const DAYS = 30;

    /** At most this many trusted browsers per user; the oldest is dropped first. */
    public const MAX_PER_USER = 10;

    public function __construct(private Clock $clock) {}

    /** Creates a trusted device and returns the plain token for the cookie. */
    public function issue(int $userId): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = $this->clock->now();
        DB::table('iam_trusted_devices')->where('user_id', $userId)->where('expires_at', '<=', self::ts($now))->delete();
        $keep = DB::table('iam_trusted_devices')->where('user_id', $userId)->orderByDesc('id')
            ->limit(self::MAX_PER_USER - 1)->pluck('id')->all();
        DB::table('iam_trusted_devices')->where('user_id', $userId)->whereNotIn('id', $keep)->delete();
        DB::table('iam_trusted_devices')->insert([
            'user_id' => $userId,
            'token_hash' => self::hash($token),
            'expires_at' => self::ts($now->modify('+'.self::DAYS.' days')),
            'created_at' => self::ts($now),
        ]);

        return $token;
    }

    /** True when the token is an unexpired trusted device of this user; marks it used. */
    public function consume(int $userId, #[\SensitiveParameter] ?string $token): bool
    {
        if ($token === null || preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
            return false;
        }
        $now = $this->clock->now();

        return DB::table('iam_trusted_devices')
            ->where('token_hash', self::hash($token))
            ->where('user_id', $userId)
            ->where('expires_at', '>', self::ts($now))
            ->update(['last_used_at' => self::ts($now)]) === 1;
    }

    public function revokeAllForUser(int $userId): void
    {
        DB::table('iam_trusted_devices')->where('user_id', $userId)->delete();
    }

    public function purgeExpired(\DateTimeImmutable $now): int
    {
        return DB::table('iam_trusted_devices')->where('expires_at', '<=', self::ts($now))->delete();
    }

    private static function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    private static function ts(\DateTimeImmutable $at): string
    {
        return $at->format('Y-m-d H:i:s.u');
    }
}
