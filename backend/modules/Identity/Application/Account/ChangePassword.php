<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Account;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Mail;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Identity\Application\Auth\PasswordPolicyMessages;
use Modules\Identity\Application\Users\UserChangeRecorder;
use Modules\Identity\Contracts\Events\PasswordChanged;
use Modules\Identity\Infrastructure\Mail\PasswordChangedMail;
use Modules\Identity\Infrastructure\Persistence\SessionRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Ulid;

/** POST /me/password (AUTH-02, SESS-02): also completes a forced password change (ADR 018 step 2). */
final readonly class ChangePassword
{
    public function __construct(
        private Hasher $hasher,
        private PasswordPolicyMessages $policy,
        private UserRepository $users,
        private SessionRepository $sessions,
        private TransactionManager $transactions,
        private UserChangeRecorder $recorder,
        private AdvancesLoginStage $stages,
        private AuthFactory $auth,
    ) {}

    public function handle(
        UserRecord $user,
        #[\SensitiveParameter] string $currentPassword,
        #[\SensitiveParameter] string $newPassword,
        Session $session,
    ): void {
        if (! $this->hasher->check($currentPassword, $user->password_hash)) {
            $this->recorder->audit('password.changed', $user, outcome: AuditOutcome::Failed);

            throw new DomainRuleViolation('VALIDATION', 'Your current password is wrong.', [
                'errors' => ['current_password' => ['Your current password is wrong.']],
            ]);
        }
        $this->policy->enforce($newPassword, $user);

        $user = $this->transactions->run(function () use ($user, $newPassword, $session): UserRecord {
            $locked = $this->users->lockForUpdate($user->id) ?? $user;
            $locked->password_hash = $this->hasher->make($newPassword);
            $locked->must_change_password = false;
            $this->users->save($locked);
            $this->sessions->deleteAllForUser($locked->id, $session->getId());
            $this->recorder->audit('password.changed', $locked);
            $this->recorder->raise(fn (Ulid $id, \DateTimeImmutable $at) => new PasswordChanged($id, $at, $locked->ulid));

            return $locked;
        });

        // The guard must hold the updated record: Sanctum's AuthenticateSession stores the password hash in the
        // session at the end of this request, and an old hash would sign the user out on the next one.
        $this->auth->guard('web')->setUser($user);

        // New session ID for the same session; the old row is destroyed (SESS-02).
        $session->migrate(true);
        $this->stages->advance($user);

        // AUTH-06: tell the account holder, after the change is committed.
        $address = $user->email();
        if ($address !== null) {
            Mail::to($address)->send(new PasswordChangedMail);
        }
    }
}
