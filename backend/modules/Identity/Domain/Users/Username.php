<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Users;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

final readonly class Username
{
    public const PATTERN = '/^[a-z0-9._-]{3,32}$/';

    private function __construct(public string $value) {}

    public static function fromInput(string $input): self
    {
        $value = strtolower(trim($input));
        if (preg_match(self::PATTERN, $value) !== 1) {
            throw new DomainRuleViolation('VALIDATION', 'Use 3 to 32 lowercase letters, digits, dots, hyphens or underscores.', [
                'errors' => ['username' => ['Use 3 to 32 lowercase letters, digits, dots, hyphens or underscores.']],
            ]);
        }

        return new self($value);
    }
}
