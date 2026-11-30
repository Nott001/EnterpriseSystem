<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Mail;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Audit\Contracts\AuditTrailQuery;
use Modules\Identity\Application\Users\SendsPasswordResetLink;
use Modules\Identity\Contracts\Events\PasswordChanged;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Mail\PasswordChangedMail;
use Modules\Identity\Infrastructure\Mail\PasswordResetMail;
use Modules\Identity\Infrastructure\Persistence\PasswordResetRepository;
use Modules\Identity\Infrastructure\Persistence\SessionRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Identity\ModuleServiceProvider;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

use function Illuminate\Support\defer;

/**
 * Forgot and reset password (AUTH-06): a 256-bit single-use token, stored as SHA-256, valid 60 minutes.
 * The same answer whether or not the account exists; a reset revokes every session and notifies the user.
 */
final readonly class PasswordResetService implements SendsPasswordResetLink
{
    public const TOKEN_MINUTES = 60;

    /** Reset mails one account can trigger through forgot-password per hour (administrator links are not capped). */
    public const MAX_REQUESTS_PER_HOUR = 3;

    public function __construct(
        private UserRepository $users,
        private PasswordResetRepository $resets,
        private SessionRepository $sessions,
        private PasswordPolicyMessages $policy,
        private Hasher $hasher,
        private TransactionManager $tx,
        private AuditLogger $audit,
        private EventBus $events,
        private UlidGenerator $ulids,
        private Clock $clock,
        private AuthFactory $auth,
        private AuditTrailQuery $auditTrail,
    ) {}

    public function requestReset(string $email): void
    {
        $user = $this->users->findByEmail($email);
        if ($user === null || $user->email() === null || ! $user->isActive()) {
            return;
        }
        // Per-account cap, so many addresses cannot flood one inbox. The answer stays 202 either way (AUTH-03).
        if ($this->requestsInLastHour($user) >= self::MAX_REQUESTS_PER_HOUR) {
            return;
        }

        $this->send($user);
    }

    /**
     * Issues a new reset link (only the newest one works) and mails it. Also used by administrators
     * (create user with a reset link, force password reset).
     *
     * The mail is sent after the HTTP response: sending it inside the request would make a known email answer
     * measurably slower than an unknown one and reveal which emails have accounts (AUTH-03).
     */
    public function send(UserRecord $user): void
    {
        $address = $user->email();
        if ($address === null) {
            return;
        }

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->tx->run(function () use ($user, $token): void {
            $this->resets->deleteForUser($user->id);
            $this->resets->create($user->id, PasswordResetRepository::tokenHash($token), $this->clock->now()->modify('+'.self::TOKEN_MINUTES.' minutes'));
            $this->audit->record('password.reset_requested', new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $user->ulid));
        });

        $url = rtrim((string) config('app.url'), '/').'/reset-password?token='.$token;
        defer(fn () => Mail::to($address)->send(new PasswordResetMail($url, self::TOKEN_MINUTES)));
    }

    public function reset(Session $session, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): void
    {
        $row = $this->resets->findValid(PasswordResetRepository::tokenHash($token), $this->clock->now());
        $user = $row === null ? null : $this->users->findById((int) $row->user_id);
        if ($row === null || $user === null || ! $user->isActive()) {
            throw self::invalidToken();
        }
        // Checked before the token is used, so the user can try another password with the same link.
        $this->policy->enforce($password, $user);
        $hash = $this->hasher->make($password);

        $this->tx->run(function () use ($row, $user, $hash): void {
            if (! $this->resets->markUsed((int) $row->id)) {
                throw self::invalidToken();
            }
            $locked = $this->users->lockForUpdate($user->id) ?? throw self::invalidToken();
            $locked->password_hash = $hash;
            $locked->must_change_password = false;
            $locked->failed_attempts = 0;
            $locked->locked_until = null;
            $this->users->save($locked);
            $this->resets->deleteForUser($locked->id);
            $this->sessions->deleteAllForUser($locked->id);
            $this->audit->record('password.reset', new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $locked->ulid));
            $this->events->publish(new PasswordChanged($this->ulids->generate(), $this->clock->now(), $locked->ulid));
        });

        // The requester's own session must not survive either, if it belongs to this user.
        $guard = $this->auth->guard('web');
        if ($guard->id() === $user->id || $session->get(SessionKeys::PENDING_USER_ID) === $user->id) {
            $guard->logout();
            $session->invalidate();
        }

        $address = $user->email();
        if ($address !== null) {
            Mail::to($address)->send(new PasswordChangedMail);
        }
    }

    private function requestsInLastHour(UserRecord $user): int
    {
        $since = $this->clock->now()->modify('-1 hour');
        $recent = $this->auditTrail->recentForUser($user->ulid, ['password.reset_requested'], self::MAX_REQUESTS_PER_HOUR);

        return count(array_filter($recent, fn ($entry) => $entry->occurredAt > $since));
    }

    public static function invalidToken(): DomainRuleViolation
    {
        return new DomainRuleViolation('RESET_TOKEN_INVALID', 'This reset link is invalid or has expired. Request a new one.');
    }
}
