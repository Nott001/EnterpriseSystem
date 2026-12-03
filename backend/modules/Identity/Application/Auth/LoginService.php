<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Session\Session;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Contracts\Events\LoginFailed;
use Modules\Identity\Infrastructure\Persistence\LoginAttemptRepository;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\TrustedDeviceRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Identity\ModuleServiceProvider;
use Modules\Shared\Application\EventBus;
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
        private EventBus $events,
        private UlidGenerator $ulids,
        private Clock $clock,
        private FailedAttempts $failures,
        private SignInCompleter $completer,
        private AuthSession $authSession,
        private TrustedDeviceRepository $trustedDevices,
    ) {}

    public static function invalidCredentials(): Unauthenticated
    {
        return new Unauthenticated('AUTH_INVALID_CREDENTIALS', self::INVALID_MESSAGE, self::INVALID_TITLE);
    }

    /** @param  string|null  $deviceToken  the trusted-device cookie, if any (ADR 040 item 2) */
    public function attempt(Session $session, string $username, #[\SensitiveParameter] string $password, ?string $ip, #[\SensitiveParameter] ?string $deviceToken = null): LoginStatus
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
                $this->audit->record('auth.login', $subject, outcome: AuditOutcome::Failed);
                $this->events->publish(new LoginFailed($this->ulids->generate(), $now, $user->ulid));
                $this->failures->register($user, $ip);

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
            throw FailedAttempts::lockedException(max(1, $result['lockedFor'] ?? 1));
        }
        if ($result['outcome'] !== 'ok') {
            throw self::invalidCredentials();
        }

        $user = $result['user'];
        if ($this->mfa->isConfirmed($user->id)) {
            // A browser the user trusted at the MFA step skips the code; the password was still checked above.
            $trusted = $this->tx->run(function () use ($user, $deviceToken): bool {
                $ok = $this->trustedDevices->consume($user->id, $deviceToken);
                if ($ok) {
                    $this->audit->record('auth.mfa_trusted_device', new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $user->ulid));
                }

                return $ok;
            });
            if ($trusted) {
                return LoginStatus::forStage($this->completer->complete($session, $user));
            }
            $this->authSession->beginPendingMfa($session, $user);

            return LoginStatus::MfaRequired;
        }

        return LoginStatus::forStage($this->completer->complete($session, $user));
    }
}
