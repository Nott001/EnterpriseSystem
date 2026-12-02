<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/** A user whose credentials were just checked at a POS terminal (spec 09 §5). */
final readonly class VerifiedSupervisor
{
    /** @param  list<string>  $permissions */
    public function __construct(
        public string $ulid,
        public string $displayName,
        public array $permissions,
    ) {}

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }
}
