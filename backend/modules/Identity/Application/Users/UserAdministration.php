<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Users;

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Contracts\EmployeeLookup;
use Modules\Identity\Contracts\Events\MfaChanged;
use Modules\Identity\Contracts\Events\RolesChanged;
use Modules\Identity\Contracts\Events\UserCreated;
use Modules\Identity\Contracts\Events\UserDisabled;
use Modules\Identity\Contracts\UserIdentity;
use Modules\Identity\Domain\Passwords\PasswordContext;
use Modules\Identity\Domain\Roles\RoleGrantRules;
use Modules\Identity\Domain\Roles\RoleInfo;
use Modules\Identity\Domain\Roles\SuperAdminRules;
use Modules\Identity\Domain\Users\EmailAddress;
use Modules\Identity\Domain\Users\Username;
use Modules\Identity\Infrastructure\Mail\EmailChangedMail;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\PasswordResetRepository;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\SessionRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Ulid;

use function Illuminate\Support\defer;

/**
 * User administration (spec 05 §3, AC-04 to AC-06). Every change and its audit row share one transaction.
 *
 * Check order: self-modification (AC-04), then the Super Admin count (AC-06), then grant rights (AC-05).
 * Actions that could hand an account to someone else or lock its owner out (edit, disable, enable, reset MFA,
 * force a password reset) on an account holding a privileged role also need users.grant_privileged, so an
 * IT Admin can't take over an administrator account by changing its email and resetting its password and MFA.
 */
final readonly class UserAdministration
{
    public const INITIAL_RESET_LINK = 'reset_link';

    public const INITIAL_GENERATED = 'generated';

    public function __construct(
        private UserRepository $users,
        private RoleRepository $roles,
        private MfaRepository $mfa,
        private SessionRepository $sessions,
        private PasswordResetRepository $resets,
        private TransactionManager $transactions,
        private UserChangeRecorder $recorder,
        private SuperAdminGuard $superAdmins,
        private InitialPasswordGenerator $passwords,
        private SendsPasswordResetLink $resetLinks,
        private Hasher $hasher,
        private EmployeeLookup $employees,
    ) {}

    /**
     * @param  array{username: string, display_name: string, email?: string|null, roles: list<string>, status?: string, must_change_password?: bool, initial_password?: string, reason?: string|null, employee_id?: string|null}  $input
     * @return array{0: UserRecord, 1: string|null} the user and, for a generated password, the one-time password
     */
    public function create(array $input, UserIdentity $actor): array
    {
        $username = Username::fromInput($input['username'])->value;
        $displayName = trim($input['display_name']);
        $email = self::normalisedEmail($input['email'] ?? null);
        $status = $input['status'] ?? UserRecord::STATUS_ACTIVE;
        $initial = $input['initial_password'] ?? self::INITIAL_RESET_LINK;
        $reason = self::reason($input['reason'] ?? null);
        if ($email === null && $initial !== self::INITIAL_GENERATED) {
            throw self::validation('initial_password', 'An account without an email can only get a one-time password.');
        }
        $newRoles = $this->roles->infoByCodes($input['roles']);
        $employee = $this->employeeFor($input['employee_id'] ?? null);
        if ($employee !== null && $reason === null) {
            throw self::linkReasonMissing();
        }

        $password = $initial === self::INITIAL_GENERATED
            ? $this->passwords->generate(new PasswordContext($username, $email, $displayName))
            : null;

        $user = $this->superAdmins->serialised(function () use ($username, $displayName, $email, $status, $input, $newRoles, $reason, $password, $actor, $employee): UserRecord {
            if ($status === UserRecord::STATUS_ACTIVE && self::holdsSuperAdmin($newRoles)) {
                $this->superAdmins->assertChange(+1);
            }
            RoleGrantRules::assertCanSetRoles($actor->ulid, '', $actor->permissions, $newRoles, [], $reason);
            $this->assertUnique($username, $email, null);
            $this->assertEmployeeFree($employee, null);

            try {
                $user = $this->users->create(
                    username: $username,
                    displayName: $displayName,
                    email: $email,
                    // A reset-link account gets a random password nobody knows until the link is used.
                    passwordHash: $this->hasher->make($password ?? bin2hex(random_bytes(32))),
                    status: $status,
                    mustChangePassword: $input['must_change_password'] ?? true,
                    createdBy: $actor->ulid,
                    employeeUlid: $employee,
                );
            } catch (UniqueConstraintViolationException) {
                $this->assertUnique($username, $email, null);
                $this->assertEmployeeFree($employee, null);

                throw self::taken('USERNAME_TAKEN', 'username', 'This username is already taken.');
            }
            $codes = self::codes($newRoles);
            $this->roles->setRoles($user->id, $codes, $actor->ulid, $reason);
            $this->recorder->audit('user.created', $user, [], UserChangeRecorder::snapshot($user, $codes), $reason);
            $this->recorder->raise(fn (Ulid $id, \DateTimeImmutable $at) => new UserCreated($id, $at, $user->ulid));
            if ($email !== null && $password === null) {
                $this->transactions->afterCommit(fn () => $this->resetLinks->send($user));
            }

            return $user;
        });

        return [$user, $password];
    }

    /** @param array{display_name?: string, email?: string|null, employee_id?: string|null, reason?: string|null} $input */
    public function update(UserRecord $target, int $expectedVersion, array $input, UserIdentity $actor): UserRecord
    {
        $previousAddress = null;
        $employee = array_key_exists('employee_id', $input) ? $this->employeeFor($input['employee_id']) : null;
        $reason = self::reason($input['reason'] ?? null);
        $updated = $this->transactions->run(function () use ($target, $expectedVersion, $input, $actor, $employee, $reason, &$previousAddress): UserRecord {
            $user = $this->lockTarget($target);
            if ($user->version !== $expectedVersion) {
                throw new PreconditionFailed;
            }
            $this->assertMayManagePrivileged($user, $actor);
            $roles = $this->roleCodes($user);
            $before = UserChangeRecorder::snapshot($user, $roles);

            if (array_key_exists('display_name', $input)) {
                $user->display_name = trim((string) $input['display_name']);
            }
            if (array_key_exists('email', $input)) {
                $email = self::normalisedEmail($input['email']);
                if ($email !== null && $this->users->emailTaken($email, $user->id)) {
                    throw self::emailTaken();
                }
                $oldAddress = $user->email();
                $this->users->applyEmail($user, $email);
                if ($user->isDirty('email_bidx')) {
                    // A reset link already sent to the old address must stop working.
                    $this->resets->deleteForUser($user->id);
                    $previousAddress = $oldAddress;
                }
            }
            $relinked = array_key_exists('employee_id', $input) && $employee !== $user->employee_ulid;
            if ($relinked) {
                // ADR 034 item 2 (Spec 07 security finding 1): My Payslips trusts this link, so nobody may point
                // their own account at an employee, and every change carries a reason into the audit trail.
                $this->assertNotSelf($user, $actor, "You can't change the employee link on your own account.");
                if ($reason === null) {
                    throw self::linkReasonMissing();
                }
                $this->assertEmployeeFree($employee, $user->id);
                $user->employee_ulid = $employee;
            }
            if (! $user->isDirty()) {
                return $user;
            }
            try {
                $this->users->save($user);
            } catch (UniqueConstraintViolationException) {
                $this->assertEmployeeFree($employee, $user->id);

                throw self::emailTaken();
            }
            $this->recorder->audit('user.updated', $user, $before, UserChangeRecorder::snapshot($user, $roles), $relinked ? $reason : null);

            return $user;
        });

        // Security review: tell the old address, so an email change cannot quietly redirect a reset link.
        if (is_string($previousAddress)) {
            $address = $previousAddress;
            defer(fn () => Mail::to($address)->send(new EmailChangedMail));
        }

        return $updated;
    }

    /** @param list<string> $roleCodes */
    public function setRoles(UserRecord $target, array $roleCodes, ?string $reason, UserIdentity $actor): UserRecord
    {
        $this->assertNotSelf($target, $actor, "You can't change your own roles.");
        $reason = self::reason($reason);

        return $this->superAdmins->serialised(function () use ($target, $roleCodes, $reason, $actor): UserRecord {
            $user = $this->lockTarget($target);
            $oldRoles = $this->roles->rolesOf($user->id);
            $newRoles = $this->roles->infoByCodes($roleCodes);
            if ($user->isActive()) {
                $this->superAdmins->assertChange((int) self::holdsSuperAdmin($newRoles) - (int) self::holdsSuperAdmin($oldRoles));
            }
            RoleGrantRules::assertCanSetRoles($actor->ulid, $user->ulid, $actor->permissions, $newRoles, $oldRoles, $reason);

            $before = self::codes($oldRoles);
            $after = self::codes($newRoles);
            $this->roles->setRoles($user->id, $after, $actor->ulid, $reason);
            $this->users->save($user); // roles are part of the resource, so the ETag changes
            // A privilege change ends the target's sessions; they sign in again with the new roles (SESS-02).
            $this->sessions->deleteAllForUser($user->id);
            $this->recorder->audit('user.roles_changed', $user, ['roles' => $before], ['roles' => $after], $reason);
            $this->recorder->raise(fn (Ulid $id, \DateTimeImmutable $at) => new RolesChanged($id, $at, $user->ulid, $before, $after));

            return $user;
        });
    }

    public function disable(UserRecord $target, string $reason, UserIdentity $actor): UserRecord
    {
        $this->assertNotSelf($target, $actor, "You can't disable your own account.");

        return $this->superAdmins->serialised(function () use ($target, $reason, $actor): UserRecord {
            $user = $this->lockTarget($target);
            if (! $user->isActive()) {
                return $user;
            }
            $this->superAdmins->assertChange(self::holdsSuperAdmin($this->roles->rolesOf($user->id)) ? -1 : 0);
            $this->assertMayManagePrivileged($user, $actor);

            return $this->disableLocked($user, $reason);
        });
    }

    /**
     * Disables a locked, active account: sessions deleted, audited, UserDisabled raised. Also used by OPS-03.
     */
    public function disableLocked(UserRecord $user, string $reason): UserRecord
    {
        $user->status = UserRecord::STATUS_DISABLED;
        $this->users->save($user);
        $this->sessions->deleteAllForUser($user->id);
        $this->resets->deleteForUser($user->id);
        $this->recorder->audit('user.disabled', $user, ['status' => UserRecord::STATUS_ACTIVE], ['status' => UserRecord::STATUS_DISABLED], $reason);
        $this->recorder->raise(fn (Ulid $id, \DateTimeImmutable $at) => new UserDisabled($id, $at, $user->ulid, $reason));

        return $user;
    }

    public function enable(UserRecord $target, UserIdentity $actor): UserRecord
    {
        $this->assertNotSelf($target, $actor, "You can't enable your own account.");

        return $this->superAdmins->serialised(function () use ($target, $actor): UserRecord {
            $user = $this->lockTarget($target);
            if ($user->isActive()) {
                return $user;
            }
            $this->superAdmins->assertChange(self::holdsSuperAdmin($this->roles->rolesOf($user->id)) ? +1 : 0);
            $this->assertMayManagePrivileged($user, $actor);
            $user->status = UserRecord::STATUS_ACTIVE;
            $this->users->save($user);
            $this->recorder->audit('user.enabled', $user, ['status' => UserRecord::STATUS_DISABLED], ['status' => UserRecord::STATUS_ACTIVE]);

            return $user;
        });
    }

    public function unlock(UserRecord $target): UserRecord
    {
        return $this->transactions->run(function () use ($target): UserRecord {
            $user = $this->lockTarget($target);
            $before = ['failed_attempts' => $user->failed_attempts, 'locked' => $user->locked_until !== null];
            $user->failed_attempts = 0;
            $user->locked_until = null;
            $this->users->save($user);
            $this->recorder->audit('user.unlocked', $user, $before, ['failed_attempts' => 0, 'locked' => false]);

            return $user;
        });
    }

    public function resetMfa(UserRecord $target, string $reason, UserIdentity $actor): UserRecord
    {
        $this->assertNotSelf($target, $actor, "You can't reset your own MFA here. Use My Account.");

        return $this->transactions->run(function () use ($target, $reason, $actor): UserRecord {
            $user = $this->lockTarget($target);
            $this->assertMayManagePrivileged($user, $actor);
            $this->mfa->delete($user->id);
            $this->users->save($user); // mfa_enrolled changes, so the ETag changes
            // Whoever holds the old authenticator or a signed-in device is cut off.
            $this->sessions->deleteAllForUser($user->id);
            $this->recorder->audit('user.mfa_reset', $user, reason: $reason);
            $this->recorder->raise(fn (Ulid $id, \DateTimeImmutable $at) => new MfaChanged($id, $at, $user->ulid, 'reset'));

            return $user;
        });
    }

    public function forcePasswordReset(UserRecord $target, UserIdentity $actor): UserRecord
    {
        return $this->transactions->run(function () use ($target, $actor): UserRecord {
            $user = $this->lockTarget($target);
            $this->assertMayManagePrivileged($user, $actor);
            $before = $user->must_change_password;
            $user->must_change_password = true;
            $this->users->save($user);
            // Existing sessions would otherwise keep working without the new password.
            $this->sessions->deleteAllForUser($user->id);
            $this->recorder->audit('user.password_reset_forced', $user, ['must_change_password' => $before], ['must_change_password' => true]);
            if ($user->email_enc !== null) {
                $this->transactions->afterCommit(fn () => $this->resetLinks->send($user));
            }

            return $user;
        });
    }

    /**
     * ADR 041: a one-time password for an account whose email cannot get a reset link. The user must change it at
     * the next sign-in; their sessions, trusted devices and open reset links end. The password is never audited.
     *
     * @return array{0: UserRecord, 1: string} the user and the one-time password, shown once
     */
    public function resetWithOneTimePassword(UserRecord $target, UserIdentity $actor): array
    {
        return $this->transactions->run(function () use ($target, $actor): array {
            $user = $this->lockTarget($target);
            $this->assertNotSelf($user, $actor, 'Use My account to change your own password.');
            $this->assertMayManagePrivileged($user, $actor);
            $password = $this->passwords->generate(new PasswordContext($user->username, $user->email(), $user->display_name));
            $before = $user->must_change_password;
            $user->password_hash = $this->hasher->make($password);
            $user->must_change_password = true;
            $this->users->save($user);
            $this->sessions->deleteAllForUser($user->id);
            $this->resets->deleteForUser($user->id);
            $this->recorder->audit('user.password_reset_one_time', $user, ['must_change_password' => $before], ['must_change_password' => true]);

            return [$user, $password];
        });
    }

    public function revokeSessions(UserRecord $target): UserRecord
    {
        return $this->transactions->run(function () use ($target): UserRecord {
            $user = $this->lockTarget($target);
            $this->sessions->deleteAllForUser($user->id);
            $this->recorder->audit('user.sessions_revoked', $user);

            return $user;
        });
    }

    private function lockTarget(UserRecord $target): UserRecord
    {
        return $this->users->lockForUpdate($target->id) ?? throw new \LogicException('User row vanished.');
    }

    private function assertNotSelf(UserRecord $target, UserIdentity $actor, string $message): void
    {
        if ($target->ulid === $actor->ulid) {
            throw new DomainRuleViolation('USER_SELF_MODIFICATION', $message);
        }
    }

    private function assertMayManagePrivileged(UserRecord $user, UserIdentity $actor): void
    {
        if ($actor->can('users.grant_privileged')) {
            return;
        }
        foreach ($this->roles->rolesOf($user->id) as $role) {
            if ($role->isPrivileged) {
                throw new DomainRuleViolation('ROLE_GRANT_FORBIDDEN', 'Only a Super Admin can change an account that holds a privileged role.');
            }
        }
    }

    /** The employee ULID to link (null for none), checked through EmployeeLookup (ADR 024, spec 07). */
    private function employeeFor(?string $employeeUlid): ?string
    {
        if ($employeeUlid === null || $employeeUlid === '') {
            return null;
        }
        if (! $this->employees->isAvailable() || $this->employees->find($employeeUlid) === null) {
            $message = 'Choose an employee from the list.';

            throw new DomainRuleViolation('EMPLOYEE_NOT_FOUND', $message, ['errors' => ['employee_id' => [$message]]]);
        }

        return $employeeUlid;
    }

    /** One account per employee (uq_iam_users_employee_ulid). */
    private function assertEmployeeFree(?string $employeeUlid, ?int $exceptId): void
    {
        if ($employeeUlid !== null && $this->users->employeeLinked($employeeUlid, $exceptId)) {
            $message = 'This employee already has a user account.';

            throw new Conflict('EMPLOYEE_ALREADY_LINKED', $message, ['errors' => ['employee_id' => [$message]]]);
        }
    }

    private function assertUnique(string $username, ?string $email, ?int $exceptId): void
    {
        if ($this->users->usernameTaken($username)) {
            throw self::taken('USERNAME_TAKEN', 'username', 'This username is already taken.');
        }
        if ($email !== null && $this->users->emailTaken($email, $exceptId)) {
            throw self::emailTaken();
        }
    }

    /** @return list<string> */
    private function roleCodes(UserRecord $user): array
    {
        return self::codes($this->roles->rolesOf($user->id));
    }

    /**
     * @param  list<RoleInfo>  $roles
     * @return list<string>
     */
    private static function codes(array $roles): array
    {
        return array_values(array_map(fn (RoleInfo $r) => $r->code, $roles));
    }

    /** @param list<RoleInfo> $roles */
    private static function holdsSuperAdmin(array $roles): bool
    {
        return in_array(SuperAdminRules::ROLE, self::codes($roles), true);
    }

    private static function normalisedEmail(?string $email): ?string
    {
        $normal = $email === null ? '' : EmailAddress::normalise($email);

        return $normal === '' ? null : $normal;
    }

    private static function linkReasonMissing(): DomainRuleViolation
    {
        return self::validation('reason', 'Give a reason for linking this account to an employee.');
    }

    private static function reason(?string $reason): ?string
    {
        $reason = $reason === null ? null : trim($reason);

        return $reason === '' ? null : $reason;
    }

    private static function emailTaken(): DomainRuleViolation
    {
        return self::taken('EMAIL_TAKEN', 'email', 'This email is already used by another account.');
    }

    private static function taken(string $code, string $field, string $message): DomainRuleViolation
    {
        return new DomainRuleViolation($code, $message, ['errors' => [$field => [$message]]]);
    }

    private static function validation(string $field, string $message): DomainRuleViolation
    {
        return new DomainRuleViolation('VALIDATION', $message, ['errors' => [$field => [$message]]]);
    }
}
