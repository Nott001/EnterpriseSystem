<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** Public identifier: 26-character uppercase Crockford base32 ULID. */
final readonly class Ulid implements \Stringable
{
    private const PATTERN = '/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/';

    public function __construct(public string $value)
    {
        if (! self::isValid($value)) {
            throw new DomainRuleViolation('INVALID_ULID', 'The identifier is not a valid ULID.');
        }
    }

    public static function isValid(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
