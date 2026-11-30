<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Roles;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** AC-04 (no self-change), AC-05 (privileged grants need users.grant_privileged and a reason). */
final class RoleGrantRules
{
    /**
     * @param  list<string>  $actorPermissions
     * @param  list<RoleInfo>  $newRoles
     * @param  list<RoleInfo>  $oldRoles
     */
    public static function assertCanSetRoles(
        string $actorUlid,
        string $targetUlid,
        array $actorPermissions,
        array $newRoles,
        array $oldRoles,
        ?string $reason,
    ): void {
        if ($actorUlid === $targetUlid) {
            throw new DomainRuleViolation('USER_SELF_MODIFICATION', "You can't change your own roles.");
        }

        $old = self::privilegedCodes($oldRoles);
        $new = self::privilegedCodes($newRoles);
        $changed = array_diff($new, $old) !== [] || array_diff($old, $new) !== [];
        if (! $changed) {
            return;
        }
        if (! in_array('users.grant_privileged', $actorPermissions, true)) {
            throw new DomainRuleViolation('ROLE_GRANT_FORBIDDEN', 'Only a Super Admin can grant or remove privileged roles.');
        }
        if ($reason === null || trim($reason) === '') {
            throw new DomainRuleViolation('VALIDATION', 'Give a reason for changing a privileged role.', [
                'errors' => ['reason' => ['Give a reason for changing a privileged role.']],
            ]);
        }
    }

    /**
     * @param  list<RoleInfo>  $roles
     * @return list<string>
     */
    private static function privilegedCodes(array $roles): array
    {
        return array_values(array_map(
            fn (RoleInfo $r) => $r->code,
            array_filter($roles, fn (RoleInfo $r) => $r->isPrivileged),
        ));
    }
}
