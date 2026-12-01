<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Modules\Identity\Domain\Passwords\PasswordContext;
use Modules\Identity\Domain\Passwords\PasswordPolicy;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** AUTH-02 violations as the messages shown under the password field (spec 05 plan, Task 4). */
final readonly class PasswordPolicyMessages
{
    public const MESSAGES = [
        'TOO_SHORT' => 'Use at least 12 characters.',
        'TOO_LONG' => 'Use at most 128 characters.',
        'BREACHED' => 'This password is too common. Choose a different one.',
        'CONTAINS_PERSONAL_INFO' => "Don't use your name, username or email in your password.",
    ];

    public function __construct(private PasswordPolicy $policy, private PasswordMinimum $minimum) {}

    /**
     * @param  list<string>  $codes  PasswordPolicy::violations() codes
     * @return list<string>
     */
    public static function for(array $codes, int $minLength = PasswordPolicy::MIN): array
    {
        return array_values(array_map(
            fn (string $c) => $c === 'TOO_SHORT' ? "Use at least {$minLength} characters." : (self::MESSAGES[$c] ?? 'Choose a different password.'),
            $codes,
        ));
    }

    /**
     * Throws 422 PASSWORD_POLICY with errors[$field] when there are violations.
     *
     * @param  list<string>  $codes
     */
    public static function throwIfAny(array $codes, string $field = 'password', int $minLength = PasswordPolicy::MIN): void
    {
        if ($codes !== []) {
            throw new DomainRuleViolation('PASSWORD_POLICY', 'Choose a different password.', ['errors' => [$field => self::for($codes, $minLength)]]);
        }
    }

    /** Checks a new password for the given account and throws PASSWORD_POLICY when it is not allowed. */
    public function enforce(#[\SensitiveParameter] string $password, UserRecord $user, string $field = 'password'): void
    {
        $min = $this->minimum->length();
        self::throwIfAny($this->policy->violations($password, new PasswordContext($user->username, $user->email(), $user->display_name), $min), $field, $min);
    }
}
