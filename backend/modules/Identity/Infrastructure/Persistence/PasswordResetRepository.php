<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Domain\Clock;

/** Reset tokens are stored as SHA-256 only; the plain token exists only in the email. */
final readonly class PasswordResetRepository
{
    public function __construct(private Clock $clock) {}

    public static function tokenHash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    public function create(int $userId, string $tokenHash, \DateTimeImmutable $expires): void
    {
        DB::table('iam_password_resets')->insert([
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'expires_at' => $expires->format('Y-m-d H:i:s.u'),
            'created_at' => $this->clock->now()->format('Y-m-d H:i:s.u'),
        ]);
    }

    /** @return object{id:int, user_id:int}|null an unused, unexpired token */
    public function findValid(string $tokenHash, \DateTimeImmutable $now): ?object
    {
        /** @var object{id:int, user_id:int}|null */
        return DB::table('iam_password_resets')
            ->where('token_hash', $tokenHash)
            ->whereNull('used_at')
            ->where('expires_at', '>', $now->format('Y-m-d H:i:s.u'))
            ->first(['id', 'user_id']);
    }

    /** Conditional, so two parallel resets with one token cannot both succeed. */
    public function markUsed(int $id): bool
    {
        return DB::table('iam_password_resets')->where('id', $id)->whereNull('used_at')
            ->update(['used_at' => $this->clock->now()->format('Y-m-d H:i:s.u')]) === 1;
    }

    public function deleteForUser(int $userId): void
    {
        DB::table('iam_password_resets')->where('user_id', $userId)->delete();
    }

    public function purge(\DateTimeImmutable $cutoff): int
    {
        return DB::table('iam_password_resets')
            ->where(fn ($q) => $q->where('expires_at', '<', $cutoff->format('Y-m-d H:i:s.u'))->orWhereNotNull('used_at'))
            ->where('created_at', '<', $cutoff->format('Y-m-d H:i:s.u'))
            ->delete();
    }
}
