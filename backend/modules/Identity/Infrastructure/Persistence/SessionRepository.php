<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;

/** The framework `sessions` table (SESSION_DRIVER=database). */
final class SessionRepository
{
    public static function publicId(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    /** @return list<SessionInfo> most recently active first */
    public function listForUser(int $userId): array
    {
        return array_values(DB::table('sessions')->where('user_id', $userId)->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $s) => new SessionInfo(
                self::publicId((string) $s->id),
                $s->ip_address === null ? null : (string) $s->ip_address,
                $s->user_agent === null ? null : (string) $s->user_agent,
                (int) $s->last_activity,
            ))->all());
    }

    public function deleteByPublicId(int $userId, string $publicId): bool
    {
        foreach (DB::table('sessions')->where('user_id', $userId)->pluck('id') as $id) {
            if (hash_equals(self::publicId((string) $id), $publicId)) {
                return DB::table('sessions')->where('id', $id)->where('user_id', $userId)->delete() === 1;
            }
        }

        return false;
    }

    /**
     * Ends the user's sessions. Every caller is a security event (password change or reset, disable, MFA reset,
     * "sign out everywhere"), so the user's trusted devices are revoked too (ADR 040 item 2).
     */
    public function deleteAllForUser(int $userId, ?string $exceptSessionId = null): int
    {
        DB::table('iam_trusted_devices')->where('user_id', $userId)->delete();

        return DB::table('sessions')->where('user_id', $userId)
            ->when($exceptSessionId !== null, fn ($q) => $q->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
