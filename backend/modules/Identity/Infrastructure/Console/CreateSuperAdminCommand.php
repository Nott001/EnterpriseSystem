<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Hashing\Hasher;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Application\Auth\PasswordMinimum;
use Modules\Identity\Application\Users\SuperAdminGuard;
use Modules\Identity\Contracts\Events\UserCreated;
use Modules\Identity\Domain\Passwords\PasswordContext;
use Modules\Identity\Domain\Passwords\PasswordPolicy;
use Modules\Identity\Domain\Roles\SuperAdminRules;
use Modules\Identity\Domain\Users\EmailAddress;
use Modules\Identity\Domain\Users\Username;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Identity\ModuleServiceProvider;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\AppException;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

/**
 * AUTH-08, ADR 024: creates a Super Admin with a generated one-time password, printed once, and a forced
 * password change. The role requires MFA, so enrolment follows at first sign-in. At most three may exist.
 */
final class CreateSuperAdminCommand extends Command
{
    private const PASSWORD_LENGTH = 20;

    /** No look-alike characters (0/O, 1/l/I). */
    private const ALPHABET = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    protected $signature = 'iam:create-super-admin
        {--username= : Login name: 3-32 lowercase letters, digits, dots, hyphens or underscores}
        {--email= : Email for notifications and password reset (optional)}
        {--display-name= : Name shown in the app}';

    protected $description = 'Create a Super Admin account with a one-time password (refuses when 3 exist).';

    public function handle(
        UserRepository $users,
        RoleRepository $roles,
        PasswordPolicy $policy,
        Hasher $hasher,
        SuperAdminGuard $guard,
        AuditLogger $audit,
        EventBus $events,
        UlidGenerator $ulids,
        Clock $clock,
        PasswordMinimum $minimum,
    ): int {
        try {
            $username = Username::fromInput($this->value('username', 'Username'))->value;
            $emailInput = trim($this->value('email', 'Email (optional)', required: false));
            $email = $emailInput === '' ? null : EmailAddress::normalise($emailInput);
            $displayName = trim($this->value('display-name', 'Display name'));

            if ($displayName === '' || mb_strlen($displayName) > 100) {
                throw new DomainRuleViolation('VALIDATION', 'Enter a display name of 1 to 100 characters.');
            }
            if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new DomainRuleViolation('VALIDATION', 'Enter a valid email address.');
            }
            if ($users->usernameTaken($username)) {
                throw new DomainRuleViolation('USERNAME_TAKEN', 'This username is already taken.');
            }
            if ($email !== null && $users->emailTaken($email)) {
                throw new DomainRuleViolation('EMAIL_TAKEN', 'This email is already used by another account.');
            }

            $password = $this->generatePassword($policy, new PasswordContext($username, $email, $displayName), $minimum->length());
            $hash = $hasher->make($password);

            // Same lock as the administrator actions, so the CLI cannot race them past the limit (AC-06).
            $guard->serialised(function () use ($users, $roles, $audit, $events, $ulids, $clock, $username, $email, $displayName, $hash): void {
                SuperAdminRules::assertCountAfterChange($users->activeSuperAdminCount() + 1);
                $user = $users->create($username, $displayName, $email, $hash, mustChangePassword: true);
                $roles->setRoles($user->id, [SuperAdminRules::ROLE], null, 'Created by iam:create-super-admin');
                $audit->record(
                    'user.created',
                    new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $user->ulid),
                    after: ['username' => $username, 'display_name' => $displayName, 'email' => $email, 'roles' => [SuperAdminRules::ROLE], 'must_change_password' => true],
                    reason: 'Created by iam:create-super-admin',
                );
                $events->publish(new UserCreated($ulids->generate(), $clock->now(), $user->ulid));
            });
        } catch (AppException $e) {
            $this->error($e->errorCode().': '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Super Admin {$username} created. They must change this password and set up MFA at first sign-in.");
        $this->line('One-time password: '.$password);

        return self::SUCCESS;
    }

    private function value(string $option, string $question, bool $required = true): string
    {
        $value = $this->option($option);
        if (is_string($value) && trim($value) !== '') {
            return $value;
        }
        if ($this->input->isInteractive()) {
            $answer = $this->ask($question);
            $value = is_string($answer) ? $answer : '';
        } else {
            $value = '';
        }
        if ($required && trim($value) === '') {
            throw new DomainRuleViolation('VALIDATION', "--{$option} is required.");
        }

        return $value;
    }

    private function generatePassword(PasswordPolicy $policy, PasswordContext $context, int $minLength): string
    {
        $length = max(self::PASSWORD_LENGTH, $minLength);
        do {
            $password = '';
            for ($i = 0; $i < $length; $i++) {
                $password .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while ($policy->violations($password, $context, $length) !== []);

        return $password;
    }
}
