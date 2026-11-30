<?php

declare(strict_types=1);

namespace App\Adapters;

use Modules\Audit\Contracts\ActorDirectory;
use Modules\Identity\Contracts\UserDirectory;

/** Gives the Audit module the names it shows without making Audit depend on Identity (ADR 026 item 15). */
final readonly class IdentityActorDirectory implements ActorDirectory
{
    public function __construct(private UserDirectory $users) {}

    public function displayNames(array $userUlids): array
    {
        return $this->users->displayNames($userUlids);
    }

    public function ulidForUsername(string $username): ?string
    {
        return $this->users->ulidForUsername($username);
    }
}
