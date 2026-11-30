<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Passwords;

/** Facts about the account a password must not contain (AUTH-02). */
final readonly class PasswordContext
{
    public function __construct(
        public string $username,
        public ?string $email,
        public string $displayName,
    ) {}
}
