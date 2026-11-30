<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;

/** iam_login_attempts: no raw usernames, only SHA-256 of the lowercased attempt (01b §6.2). */
final class LoginAttemptRepository
{
    public static function usernameHash(string $typedUsername): string
    {
        return hash('sha256', strtolower(trim($typedUsername)));
    }

    public function record(string $usernameHash, string $ip, bool $succeeded, \DateTimeImmutable $at): void
    {
        DB::table('iam_login_attempts')->insert([
            'username_hash' => $usernameHash,
            'ip' => substr($ip, 0, 45),
            'succeeded' => $succeeded,
            'attempted_at' => $at->format('Y-m-d H:i:s.u'),
        ]);
    }

    public function failuresSince(string $usernameHash, \DateTimeImmutable $since): int
    {
        return DB::table('iam_login_attempts')
            ->where('username_hash', $usernameHash)
            ->where('succeeded', false)
            ->where('attempted_at', '>=', $since->format('Y-m-d H:i:s.u'))
            ->count();
    }

    /** Deletes in batches, so the nightly purge never holds locks on a large range at once. */
    public function purgeOlderThan(\DateTimeImmutable $cutoff, int $batchSize = 5000): int
    {
        $total = 0;
        do {
            $deleted = DB::table('iam_login_attempts')
                ->where('attempted_at', '<', $cutoff->format('Y-m-d H:i:s.u'))
                ->orderBy('attempted_at')
                ->limit($batchSize)
                ->delete();
            $total += $deleted;
        } while ($deleted === $batchSize);

        return $total;
    }
}
