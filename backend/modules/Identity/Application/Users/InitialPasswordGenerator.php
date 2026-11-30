<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Users;

use Modules\Identity\Domain\Passwords\PasswordContext;
use Modules\Identity\Domain\Passwords\PasswordPolicy;

/** One-time initial passwords (ADR 024): 20 random characters without look-alikes, checked against the policy. */
final readonly class InitialPasswordGenerator
{
    public const LENGTH = 20;

    private const ALPHABET = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private PasswordPolicy $policy) {}

    public function generate(PasswordContext $context): string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $password = '';
            for ($i = 0; $i < self::LENGTH; $i++) {
                $password .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            if ($this->policy->violations($password, $context) === []) {
                return $password;
            }
        }

        throw new \RuntimeException('Could not generate an acceptable initial password.');
    }
}
