<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Audit\Contracts\AuditTrailQuery;
use Modules\Identity\Contracts\Events\UserLockedOut;
use Modules\Identity\Domain\Lockout\LockoutPolicy;
use Modules\Identity\Infrastructure\Persistence\LoginAttemptRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Identity\ModuleServiceProvider;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\Exceptions\Locked;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;

/**
 * The ADR 020 lockout, shared by every check of a user's secret: the password at sign-in, the MFA code at
 * sign-in, and the password or code at step-up. Failures of all three count in the same 15-minute window.
 */
final readonly class FailedAttempts
{
    public function __construct(
        private UserRepository $users,
        private LoginAttemptRepository $attempts,
        private AuditLogger $audit,
        private AuditTrailQuery $auditTrail,
        private EventBus $events,
        private UlidGenerator $ulids,
        private Clock $clock,
        private SecurityAlerts $alerts,
        private SettingsReader $settings,
    ) {}

    /** Seconds the account stays locked, or null when it is not locked. */
    public function lockedFor(UserRecord $user): ?int
    {
        $now = $this->clock->now();

        return $user->locked_until !== null && $user->locked_until > $now
            ? max(1, $user->locked_until->getTimestamp() - $now->getTimestamp())
            : null;
    }

    /**
     * Records a failure for a user whose row is locked for update in the current transaction, and locks the
     * account when the window reaches the limit. Returns the lock length in seconds, or null.
     */
    public function register(UserRecord $user, ?string $ip): ?int
    {
        $now = $this->clock->now();
        $usernameHash = LoginAttemptRepository::usernameHash($user->username);
        $this->attempts->record($usernameHash, $ip ?? '', false, $now);
        $user->failed_attempts = $user->failed_attempts + 1;
        $window = $this->attempts->failuresSince($usernameHash, $now->modify('-'.LockoutPolicy::WINDOW_SECONDS.' seconds'));
        $threshold = $this->settings->get('security', 'lockout_threshold');
        $lockSeconds = LockoutPolicy::lockSecondsAfterFailure($window, $user->failed_attempts, is_int($threshold) ? $threshold : LockoutPolicy::THRESHOLD);
        if ($lockSeconds !== null) {
            $this->lock($user, $lockSeconds, $now);
        }
        $this->users->save($user);

        return $lockSeconds;
    }

    /** A successful check of the second factor or step-up clears the count, like a successful sign-in. */
    public function clear(UserRecord $user): void
    {
        if ($user->failed_attempts !== 0) {
            $user->failed_attempts = 0;
            $this->users->save($user);
        }
    }

    public static function lockedException(int $seconds): Locked
    {
        $minutes = (int) ceil($seconds / 60);

        return new Locked(
            'AUTH_LOCKED',
            "This account is locked after too many failed sign-in attempts. Try again in {$minutes} minute".($minutes === 1 ? '.' : 's.'),
            $seconds,
            'This account is locked.',
        );
    }

    private function lock(UserRecord $user, int $seconds, \DateTimeImmutable $now): void
    {
        $subject = new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $user->ulid);
        // Second or later lockout within 24 hours (ADR 022): look before this one is written.
        $previous = $this->auditTrail->recentForUser($user->ulid, ['auth.locked'], 1);
        $repeated = $previous !== [] && $previous[0]->occurredAt > $now->modify('-24 hours');
        $until = $now->modify("+{$seconds} seconds");
        $user->locked_until = $until;
        $this->audit->record('auth.locked', $subject, after: ['locked_until' => $until->format('Y-m-d\TH:i:s\Z'), 'lock_seconds' => $seconds]);
        $this->events->publish(new UserLockedOut($this->ulids->generate(), $now, $user->ulid, $until));
        $this->alerts->raise(SecurityAlerts::ACCOUNT_LOCKED, $user->ulid);
        if ($repeated) {
            $this->alerts->raise(SecurityAlerts::REPEATED_LOCKOUT, $user->ulid);
        }
    }
}
