<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

interface UserDirectory
{
    /**
     * @param  list<string>  $ulids
     * @return array<string, string> ulid => display name; unknown ULIDs are left out.
     */
    public function displayNames(array $ulids): array;

    /** The ULID of the user with this username (any status), or null. */
    public function ulidForUsername(string $username): ?string;
}
