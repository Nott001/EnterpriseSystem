<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/** The signed-in user as other modules see it. No secrets. */
final readonly class UserIdentity
{
    /**
     * @param  list<string>  $roles  Role codes.
     * @param  list<string>  $permissions  Permission codes (union of the roles).
     * @param  string|null  $terminalUlid  POS terminal bound to the session (SessionTerminal, spec 09).
     */
    public function __construct(
        public string $ulid,
        public string $username,
        public string $displayName,
        public array $roles,
        public array $permissions,
        public ?string $employeeUlid,
        public ?string $terminalUlid,
    ) {}

    public function hasRole(string $code): bool
    {
        return in_array($code, $this->roles, true);
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }
}
