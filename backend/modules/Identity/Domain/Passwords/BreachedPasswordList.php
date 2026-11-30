<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Passwords;

interface BreachedPasswordList
{
    /** @param string $normalisedLowercase NFKC-normalised, lowercased password. */
    public function contains(string $normalisedLowercase): bool;
}
