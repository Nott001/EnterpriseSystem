<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Modules\Audit\Contracts\ActorDirectory;

/** Used until the application binds a real directory: shows ULIDs only, and no username matches. */
final class NullActorDirectory implements ActorDirectory
{
    public function displayNames(array $userUlids): array
    {
        return [];
    }

    public function ulidForUsername(string $username): ?string
    {
        return null;
    }
}
