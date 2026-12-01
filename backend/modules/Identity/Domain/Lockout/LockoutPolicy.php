<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Lockout;

/** AUTH-03 with escalation (ADR 020). */
final class LockoutPolicy
{
    public const THRESHOLD = 5;

    public const WINDOW_SECONDS = 900;

    private const BASE_SECONDS = 900;

    private const MAX_SECONDS = 86_400;

    /**
     * @param  int  $failuresInWindow  Failed attempts for this username within the last 15 minutes, this one included.
     * @param  int  $failedAttemptsSinceSuccess  The user's failed_attempts counter after this failure.
     * @param  int  $threshold  Failures in the window that lock the account (security.lockout_threshold, 3–10).
     * @return int|null Seconds to lock for, or null when no lock is due.
     */
    public static function lockSecondsAfterFailure(int $failuresInWindow, int $failedAttemptsSinceSuccess, int $threshold = self::THRESHOLD): ?int
    {
        if ($failuresInWindow < $threshold) {
            return null;
        }
        $level = intdiv(max($failedAttemptsSinceSuccess, 1) - 1, $threshold);
        if ($level >= 7) {
            return self::MAX_SECONDS;
        }

        return min(self::BASE_SECONDS * 2 ** $level, self::MAX_SECONDS);
    }
}
