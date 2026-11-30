<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Session\Session;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\ModuleServiceProvider;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;

/** Step-up re-authentication with the password or a TOTP code, valid for 10 minutes (AUTH-07). */
final readonly class ReauthService
{
    public const VALID_SECONDS = 600;

    public function __construct(
        private AuthFactory $auth,
        private Hasher $hasher,
        private MfaVerifier $verifier,
        private TransactionManager $tx,
        private AuditLogger $audit,
        private AuthSession $authSession,
        private Clock $clock,
    ) {}

    /** @return int unix time the step-up is valid until */
    public function confirm(Session $session, #[\SensitiveParameter] ?string $password, #[\SensitiveParameter] ?string $code): int
    {
        $user = $this->auth->guard('web')->user();
        if (! $user instanceof UserRecord) {
            throw new AuthenticationException;
        }
        $subject = new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $user->ulid);
        $passwordOk = $password !== null && $this->hasher->check($password, $user->password_hash);

        $ok = $this->tx->run(function () use ($user, $password, $code, $passwordOk, $subject): bool {
            // TOTP only: a recovery code is for getting in, not for step-up.
            $ok = $password !== null ? $passwordOk : ($code !== null && $this->verifier->consume($user->id, $code, allowRecoveryCode: false));
            $this->audit->record('auth.reauth', $subject, outcome: $ok ? AuditOutcome::Success : AuditOutcome::Failed);

            return $ok;
        });
        if (! $ok) {
            throw $password !== null ? LoginService::invalidCredentials() : MfaVerifier::invalidCode();
        }

        $until = $this->clock->now()->getTimestamp() + self::VALID_SECONDS;
        $this->authSession->grantReauth($session, $until);

        return $until;
    }
}
