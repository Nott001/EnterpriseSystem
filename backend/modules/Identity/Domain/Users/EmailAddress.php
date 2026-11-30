<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Users;

final class EmailAddress
{
    /** The form used for the blind index and for comparisons. */
    public static function normalise(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }
}
