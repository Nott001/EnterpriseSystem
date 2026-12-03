<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Session\Session;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Infrastructure\Persistence\TrustedDeviceRepository;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Identity\ModuleServiceProvider;
use Modules\Shared\Application\TransactionManager;

/** The MFA step of signing in: POST /auth/mfa/verify (ADR 018). */
final readonly class MfaLoginService
{
    public function __construct(
        private AuthSession $authSession,
        private UserRepository $users,
        private MfaVerifier $verifier,
        private TransactionManager $tx,
        private AuditLogger $audit,
        private SignInCompleter $completer,
        private FailedAttempts $failures,
        private TrustedDeviceRepository $trustedDevices,
    ) {}

    public function verify(Session $session, #[\SensitiveParameter] string $code, ?string $ip = null): LoginStatus
    {
        return $this->verifyCode($session, $code, $ip)->status;
    }

    /**
     * Verifies the code; with $rememberDevice, also trusts this browser for TrustedDeviceRepository::DAYS so the
     * next sign-in skips the code step (ADR 040 item 2). The plain token is returned once, for the cookie.
     */
    public function verifyCode(Session $session, #[\SensitiveParameter] string $code, ?string $ip = null, bool $rememberDevice = false): MfaVerification
    {
        $userId = $this->authSession->pendingUserId($session) ?? throw new AuthenticationException;
        $user = $this->users->findById($userId);
        if ($user === null || ! $user->isActive()) {
            $this->authSession->end($session);

            throw new AuthenticationException;
        }
        $subject = new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $user->ulid);

        /** @var array{ok: bool, lockedFor: ?int} $result */
        $result = $this->tx->run(function () use ($user, $code, $subject, $ip): array {
            $locked = $this->users->lockForUpdate($user->id) ?? $user;
            $lockedFor = $this->failures->lockedFor($locked);
            if ($lockedFor !== null) {
                $this->audit->record('auth.mfa_verified', $subject, outcome: AuditOutcome::Denied);

                return ['ok' => false, 'lockedFor' => $lockedFor];
            }
            $ok = $this->verifier->consume($locked->id, $code, allowRecoveryCode: true);
            $this->audit->record('auth.mfa_verified', $subject, outcome: $ok ? AuditOutcome::Success : AuditOutcome::Failed);
            if ($ok) {
                $this->failures->clear($locked);

                return ['ok' => true, 'lockedFor' => null];
            }

            // Wrong codes count toward the ADR 020 lockout like wrong passwords.
            return ['ok' => false, 'lockedFor' => $this->failures->register($locked, $ip)];
        });

        if ($result['lockedFor'] !== null) {
            // A locked account starts again from the password once the lock ends.
            $this->authSession->end($session);

            throw FailedAttempts::lockedException($result['lockedFor']);
        }
        if (! $result['ok']) {
            throw MfaVerifier::invalidCode();
        }

        $token = null;
        if ($rememberDevice) {
            $token = $this->tx->run(function () use ($user, $subject): string {
                $this->audit->record('auth.device_trusted', $subject);

                return $this->trustedDevices->issue($user->id);
            });
        }

        return new MfaVerification(LoginStatus::forStage($this->completer->complete($session, $user->fresh() ?? $user)), $token);
    }
}
