<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Account;

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Session\Session;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Identity\Application\Users\UserChangeRecorder;
use Modules\Identity\Contracts\Events\PasswordChanged;
use Modules\Identity\Domain\Passwords\PasswordContext;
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
        private PasswordPolicyErrors $policy,
        private UserRepository $users,
        private SessionRepository $sessions,
        private TransactionManager $transactions,
        private UserChangeRecorder $recorder,
        private AdvancesLoginStage $stages,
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
        $this->policy->assertAcceptable($newPassword, new PasswordContext($user->username, $user->email(), $user->display_name));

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

        // New session ID for the same session; the old row is destroyed (SESS-02).
        $session->migrate(true);
        $this->stages->advance($user);
    }
}
