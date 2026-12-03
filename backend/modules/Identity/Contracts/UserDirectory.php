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

    /**
     * Active users holding at least one of the permissions through their roles (ADR 029 item 4), sorted by name.
     * With $linkedToEmployee, only accounts linked to an employee (ADR 040 item 3: POS terminal operators).
     *
     * @param  list<string>  $permissions
     * @return array<string, array{username: string, display_name: string}> ulid => names
     */
    public function withAnyPermission(array $permissions, bool $linkedToEmployee = false): array;

    /** The employee linked to this user account (any status), or null (spec 12, DSAR subject resolution). */
    public function employeeUlidFor(string $userUlid): ?string;

    /** The user account linked to this employee (any status), or null. */
    public function userUlidFor(string $employeeUlid): ?string;

    /**
     * Sign-in email addresses for notifications (spec 12 breach reminders). Users without one are left out.
     *
     * @param  list<string>  $ulids
     * @return array<string, string> ulid => email
     */
    public function emails(array $ulids): array;
}
