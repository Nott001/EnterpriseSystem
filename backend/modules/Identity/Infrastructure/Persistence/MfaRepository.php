<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Persistence;

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Domain\Mfa\RecoveryCodes;
use Modules\Shared\Domain\Clock;

final readonly class MfaRepository
{
    public function __construct(private Clock $clock, private Hasher $hasher) {}

    public function get(int $userId): ?MfaState
    {
        $row = DB::table('iam_mfa')->where('user_id', $userId)->first();
        if ($row === null) {
            return null;
        }

        return new MfaState(
            Crypt::decryptString((string) $row->secret_enc),
            $row->confirmed_at === null ? null : new \DateTimeImmutable((string) $row->confirmed_at, new \DateTimeZone('UTC')),
            $row->last_used_step === null ? null : (int) $row->last_used_step,
        );
    }

    public function isConfirmed(int $userId): bool
    {
        return DB::table('iam_mfa')->where('user_id', $userId)->whereNotNull('confirmed_at')->exists();
    }

    /** Starts (or restarts) enrolment with an unconfirmed secret. */
    public function saveSecret(int $userId, #[\SensitiveParameter] string $secret): void
    {
        DB::table('iam_mfa')->updateOrInsert(
            ['user_id' => $userId],
            ['secret_enc' => Crypt::encryptString($secret), 'confirmed_at' => null, 'last_used_step' => null],
        );
    }

    public function confirm(int $userId, int $step): void
    {
        DB::table('iam_mfa')->where('user_id', $userId)->update([
            'confirmed_at' => $this->clock->now()->format('Y-m-d H:i:s.u'),
            'last_used_step' => $step,
        ]);
    }

    /** Atomic replay guard: true only for the first use of a step later than any used before. */
    public function markStepUsed(int $userId, int $step): bool
    {
        return DB::table('iam_mfa')
            ->where('user_id', $userId)
            ->where(fn ($q) => $q->whereNull('last_used_step')->orWhere('last_used_step', '<', $step))
            ->update(['last_used_step' => $step]) === 1;
    }

    public function delete(int $userId): void
    {
        DB::table('iam_mfa')->where('user_id', $userId)->delete();
        DB::table('iam_recovery_codes')->where('user_id', $userId)->delete();
        // Devices trusted for the old authenticator stop skipping the code step (ADR 040 item 2).
        DB::table('iam_trusted_devices')->where('user_id', $userId)->delete();
    }

    /** @param list<string> $codes Plain codes; stored as Argon2id hashes only. */
    public function replaceRecoveryCodes(int $userId, #[\SensitiveParameter] array $codes): void
    {
        DB::table('iam_recovery_codes')->where('user_id', $userId)->delete();
        DB::table('iam_recovery_codes')->insert(array_map(
            fn (string $code) => ['user_id' => $userId, 'code_hash' => $this->hasher->make(RecoveryCodes::normalise($code))],
            $codes,
        ));
    }

    /** Marks the matching unused code as used. The conditional update makes a parallel second use fail. */
    public function useRecoveryCode(int $userId, #[\SensitiveParameter] string $typed): bool
    {
        $code = RecoveryCodes::normalise($typed);
        foreach (DB::table('iam_recovery_codes')->where('user_id', $userId)->whereNull('used_at')->get(['id', 'code_hash']) as $row) {
            if ($this->hasher->check($code, (string) $row->code_hash)) {
                return DB::table('iam_recovery_codes')->where('id', $row->id)->whereNull('used_at')
                    ->update(['used_at' => $this->clock->now()->format('Y-m-d H:i:s.u')]) === 1;
            }
        }

        return false;
    }

    public function remainingRecoveryCodes(int $userId): int
    {
        return DB::table('iam_recovery_codes')->where('user_id', $userId)->whereNull('used_at')->count();
    }
}
