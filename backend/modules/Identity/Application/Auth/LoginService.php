<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Session\Session;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Audit\Contracts\AuditTrailQuery;
use Modules\Identity\Contracts\Events\LoginFailed;
use Modules\Identity\Contracts\Events\UserLockedOut;
use Modules\Identity\Domain\Lockout\LockoutPolicy;
use Modules\Identity\Infrastructure\Persistence\LoginAttemptRepository;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Identity\ModuleServiceProvider;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\Exceptions\Locked;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;

/**
 * The password step of signing in (AUTH-03, AUTH-04, ADR 018, ADR 020).
 *
 * Unknown user, wrong password and disabled account all answer the same 401. A locked account answers 423
 * only when the password was right. Failure bookkeeping runs under a row lock on the user, so two parallel
 * failures can neither skip nor double a lockout (Review Focus 1).
 */
final readonly class LoginService
{
    public const INVALID_TITLE = 'Invalid username or password.';

    public const INVALID_MESSAGE = 'Check your username and password and try again.';

    public function __construct(
        private UserRepository $users,
        private LoginAttemptRepository $attempts,
        private MfaRepository $mfa,
        private Hasher $hasher,
        private DummyPasswordHash $dummyHash,
        private TransactionManager $tx,
        private AuditLogger $audit,
        private AuditTrailQuery $auditTrail,
        private EventBus $events,
        private UlidGenerator $ulids,
        private Clock $clock,
        private SecurityAlerts $alerts,
        private SignInCompleter $completer,
        private AuthSession $authSession,
    ) {}

    public static function invalidCredentials(): Unauthenticated
    {
        return new Unauthenticated('AUTH_INVALID_CREDENTIALS', self::INVALID_MESSAGE, self::INVALID_TITLE);
    }

    public function attempt(Session $session, string $username, #[\SensitiveParameter] string $password, ?string $ip): LoginStatus
    {
        $usernameHash = LoginAttemptRepository::usernameHash($username);
        $found = $this->users->findByUsername($username);

        if ($found === null) {
            $this->hasher->check($password, $this->dummyHash->value());
            $this->tx->run(function () use ($usernameHash, $ip): void {
                $this->attempts->record($usernameHash, $ip ?? '', false, $this->clock->now());
                $this->audit->record('auth.login', outcome: AuditOutcome::Failed);
                $this->events->publish(new LoginFailed($this->ulids->generate(), $this->clock->now(), null));
            });

            throw self::invalidCredentials();
        }

        $checkedHash = $found->password_hash;
        $passwordOk = $this->hasher->check($password, $checkedHash);

        /** @var array{outcome: string, user: UserRecord, lockedFor?: int} $result */
        $result = $this->tx->run(function () use ($found, $checkedHash, $passwordOk, $usernameHash, $ip): array {
            $user = $this->users->lockForUpdate($found->id) ?? throw self::invalidCredentials();
            $now = $this->clock->now();
            $subject = new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $user->ulid);
            // A password changed between the check and the lock counts as a failure.
            $ok = $passwordOk && hash_equals($user->password_hash, $checkedHash) && $user->isActive();
            $locked = $user->locked_until !== null && $user->locked_until > $now;

            if ($locked) {
                // Recorded, but a lock is never extended by attempts made during it (ADR 020).
                $this->attempts->record($usernameHash, $ip ?? '', false, $now);
                $this->audit->record('auth.login', $subject, outcome: $ok ? AuditOutcome::Denied : AuditOutcome::Failed);
                $this->events->publish(new LoginFailed($this->ulids->generate(), $now, $user->ulid));

                /** @var \DateTimeImmutable $until */
                $until = $user->locked_until;

                return $ok
                    ? ['outcome' => 'locked', 'user' => $user, 'lockedFor' => $until->getTimestamp() - $now->getTimestamp()]
                    : ['outcome' => 'failed', 'user' => $user];
            }

            if (! $ok) {
                $this->attempts->record($usernameHash, $ip ?? '', false, $now);
                $user->failed_attempts = $user->failed_attempts + 1;
                $window = $this->attempts->failuresSince($usernameHash, $now->modify('-'.LockoutPolicy::WINDOW_SECONDS.' seconds'));
                $lockSeconds = LockoutPolicy::lockSecondsAfterFailure($window, $user->failed_attempts);
                $this->audit->record('auth.login', $subject, outcome: AuditOutcome::Failed);
                $this->events->publish(new LoginFailed($this->ulids->generate(), $now, $user->ulid));
                if ($lockSeconds !== null) {
                    $this->lock($user, $subject, $lockSeconds, $now);
                }
                $this->users->save($user);

                return ['outcome' => 'failed', 'user' => $user];
            }

            $this->attempts->record($usernameHash, $ip ?? '', true, $now);
            $user->failed_attempts = 0;
            $user->locked_until = null;
            $this->users->save($user);
            $this->audit->record('auth.login', $subject);

            return ['outcome' => 'ok', 'user' => $user];
        });

        if ($result['outcome'] === 'locked') {
            $seconds = max(1, $result['lockedFor'] ?? 1);
            $minutes = (int) ceil($seconds / 60);
            throw new Locked(
                'AUTH_LOCKED',
                "This account is locked after too many failed sign-in attempts. Try again in {$minutes} minute".($minutes === 1 ? '.' : 's.'),
                $seconds,
                'This account is locked.',
            );
        }
        if ($result['outcome'] !== 'ok') {
            throw self::invalidCredentials();
        }

        $user = $result['user'];
        if ($this->mfa->isConfirmed($user->id)) {
            $this->authSession->beginPendingMfa($session, $user);

            return LoginStatus::MfaRequired;
        }

        return LoginStatus::forStage($this->completer->complete($session, $user));
    }

    private function lock(UserRecord $user, AuditSubject $subject, int $seconds, \DateTimeImmutable $now): void
    {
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
