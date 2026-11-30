<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Modules\Identity\Domain\Mfa\Totp;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Domain\Clock;

/**
 * Checks a TOTP or recovery code (AUTH-05). A TOTP step is consumed with a conditional update, so the same
 * code sent twice, even in parallel, succeeds once (Review Focus 2). Recovery codes are single-use.
 */
final readonly class MfaVerifier
{
    public function __construct(
        private MfaRepository $mfa,
        private Totp $totp,
        private Clock $clock,
    ) {}

    public static function invalidCode(): Unauthenticated
    {
        return new Unauthenticated('AUTH_MFA_INVALID', 'Check the code and try again.', "That code didn't work.");
    }

    /** True when the code is valid and now used up. Call inside the transaction that records the outcome. */
    public function consume(int $userId, #[\SensitiveParameter] string $code, bool $allowRecoveryCode): bool
    {
        $state = $this->mfa->get($userId);
        if ($state === null || ! $state->isConfirmed()) {
            return false;
        }
        $digits = (string) preg_replace('/\s+/', '', $code);
        if (preg_match('/^\d{6}$/', $digits) === 1) {
            $step = $this->totp->verify($state->secret, $digits, $this->clock->now()->getTimestamp(), $state->lastUsedStep);

            return $step !== null && $this->mfa->markStepUsed($userId, $step);
        }

        return $allowRecoveryCode && $this->mfa->useRecoveryCode($userId, $code);
    }
}
