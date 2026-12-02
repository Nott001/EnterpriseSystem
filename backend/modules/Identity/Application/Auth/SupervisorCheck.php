<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Contracts\Hashing\Hasher;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Contracts\SupervisorCredentials;
use Modules\Identity\Contracts\VerifiedSupervisor;
use Modules\Identity\Infrastructure\Persistence\LoginAttemptRepository;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Identity\ModuleServiceProvider;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;

/** See SupervisorCredentials. Audited as `auth.supervisor_check`. */
final readonly class SupervisorCheck implements SupervisorCredentials
{
    public function __construct(
        private UserRepository $users,
        private Hasher $hasher,
        private DummyPasswordHash $dummyHash,
        private MfaRepository $mfa,
        private MfaVerifier $verifier,
        private RoleRepository $roles,
        private LoginAttemptRepository $attempts,
        private FailedAttempts $failures,
        private TransactionManager $tx,
        private AuditLogger $audit,
        private Clock $clock,
    ) {}

    public function verify(string $username, #[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $code, ?string $ip): ?VerifiedSupervisor
    {
        $found = $this->users->findByUsername($username);
        if ($found === null) {
            $this->hasher->check($password, $this->dummyHash->value());
            $this->tx->run(function () use ($username, $ip): void {
                $this->attempts->record(LoginAttemptRepository::usernameHash($username), $ip ?? '', false, $this->clock->now());
                $this->audit->record('auth.supervisor_check', outcome: AuditOutcome::Failed);
            });

            return null;
        }
        $checkedHash = $found->password_hash;
        $passwordOk = $this->hasher->check($password, $checkedHash);

        /** @var array{user: ?VerifiedSupervisor, lockedFor: ?int} $result */
        $result = $this->tx->run(function () use ($found, $checkedHash, $passwordOk, $code, $ip): array {
            $user = $this->users->lockForUpdate($found->id) ?? $found;
            $subject = new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $user->ulid);
            $lockedFor = $this->failures->lockedFor($user);
            if ($lockedFor !== null) {
                // As at login: only the correct password learns that the account is locked.
                $this->audit->record('auth.supervisor_check', $subject, outcome: AuditOutcome::Denied);

                return ['user' => null, 'lockedFor' => $passwordOk && hash_equals($user->password_hash, $checkedHash) ? $lockedFor : null];
            }
            $ok = $passwordOk && hash_equals($user->password_hash, $checkedHash) && $user->isActive() && ! $user->must_change_password;
            if ($ok && $this->mfa->isConfirmed($user->id)) {
                // TOTP only: a recovery code is for getting in, not for authorizing.
                $ok = $code !== null && $code !== '' && $this->verifier->consume($user->id, $code, allowRecoveryCode: false);
            }
            $this->audit->record('auth.supervisor_check', $subject, outcome: $ok ? AuditOutcome::Success : AuditOutcome::Failed);
            if (! $ok) {
                $this->failures->register($user, $ip); // The failure that locks the account still answers "invalid".

                return ['user' => null, 'lockedFor' => null];
            }
            $this->failures->clear($user);

            return ['user' => new VerifiedSupervisor($user->ulid, $user->display_name, $this->roles->permissionsOf($user->id)), 'lockedFor' => null];
        });

        if ($result['lockedFor'] !== null) {
            throw FailedAttempts::lockedException($result['lockedFor']);
        }

        return $result['user'];
    }
}
