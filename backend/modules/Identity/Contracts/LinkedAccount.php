<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/** The user account linked to an employee: enough for a card or an indicator, nothing secret. */
final readonly class LinkedAccount
{
    public function __construct(
        public string $userUlid,
        public string $username,
        public bool $active,
    ) {}
}
