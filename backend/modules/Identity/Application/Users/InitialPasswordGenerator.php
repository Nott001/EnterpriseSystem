<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Users;

use Modules\Identity\Application\Auth\PasswordMinimum;
use Modules\Identity\Domain\Passwords\PasswordContext;
use Modules\Identity\Domain\Passwords\PasswordPolicy;

/**
 * One-time initial passwords (ADR 024): 20 random characters without look-alikes (more when
 * security.password_min_length is higher), checked against the policy.
 */
final readonly class InitialPasswordGenerator
{
    public const LENGTH = 20;

    private const ALPHABET = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private PasswordPolicy $policy, private PasswordMinimum $minimum) {}

    public function generate(PasswordContext $context): string
    {
        $length = max(self::LENGTH, $this->minimum->length());
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $password = '';
            for ($i = 0; $i < $length; $i++) {
                $password .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            if ($this->policy->violations($password, $context, $length) === []) {
                return $password;
            }
        }

        throw new \RuntimeException('Could not generate an acceptable initial password.');
    }
}
