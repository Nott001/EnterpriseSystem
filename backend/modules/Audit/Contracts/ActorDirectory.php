<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

/**
 * Names for the people in the audit trail. Audit may not depend on Identity (01 §2), so it declares what it needs
 * and the application binds an adapter (ADR 026 item 15). The null implementation knows nobody.
 */
interface ActorDirectory
{
    /**
     * @param  list<string>  $userUlids
     * @return array<string, string> ulid => display name; unknown ULIDs are left out.
     */
    public function displayNames(array $userUlids): array;

    /** The user ULID for a username, or null when there is no such user. */
    public function ulidForUsername(string $username): ?string;
}
