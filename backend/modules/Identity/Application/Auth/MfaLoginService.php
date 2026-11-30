<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Session\Session;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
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
    ) {}

    public function verify(Session $session, #[\SensitiveParameter] string $code): LoginStatus
    {
        $userId = $this->authSession->pendingUserId($session) ?? throw new AuthenticationException;
        $user = $this->users->findById($userId);
        if ($user === null || ! $user->isActive()) {
            $this->authSession->end($session);
            throw new AuthenticationException;
        }
        $subject = new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $user->ulid);

        $ok = $this->tx->run(function () use ($user, $code, $subject): bool {
            $ok = $this->verifier->consume($user->id, $code, allowRecoveryCode: true);
            $this->audit->record('auth.mfa_verified', $subject, outcome: $ok ? AuditOutcome::Success : AuditOutcome::Failed);

            return $ok;
        });
        if (! $ok) {
            throw MfaVerifier::invalidCode();
        }

        return LoginStatus::forStage($this->completer->complete($session, $user));
    }
}
