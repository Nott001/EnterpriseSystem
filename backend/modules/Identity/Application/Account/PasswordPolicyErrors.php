<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Account;

use Modules\Identity\Domain\Passwords\PasswordContext;
use Modules\Identity\Domain\Passwords\PasswordPolicy;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * Turns PasswordPolicy violations into the 422 PASSWORD_POLICY problem with `errors.password`. The messages
 * match the authentication endpoints (spec 05 plan, Task 4) so both can share one mapper later.
 */
final readonly class PasswordPolicyErrors
{
    private const MESSAGES = [
        'TOO_SHORT' => 'Use at least 12 characters.',
        'TOO_LONG' => 'Use at most 128 characters.',
        'BREACHED' => 'This password is too common. Choose a different one.',
        'CONTAINS_PERSONAL_INFO' => "Don't use your name, username or email in your password.",
    ];

    public function __construct(private PasswordPolicy $policy) {}

    public function assertAcceptable(#[\SensitiveParameter] string $password, PasswordContext $context): void
    {
        $violations = $this->policy->violations($password, $context);
        if ($violations === []) {
            return;
        }

        throw new DomainRuleViolation('PASSWORD_POLICY', 'Choose a different password.', [
            'errors' => ['password' => array_map(fn (string $code) => self::MESSAGES[$code], $violations)],
        ]);
    }
}
