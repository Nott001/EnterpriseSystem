<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Roles;

use Modules\Identity\Domain\Roles\RoleInfo;
use Modules\Settings\Contracts\SettingsReader;

/**
 * AUTH-05 and ADR 026 item 5: a user must use MFA when any of their roles is seeded with requires_mfa, or is one
 * of the optional roles an administrator added in security.mfa_extra_roles.
 */
final readonly class MfaRequirement
{
    public function __construct(private SettingsReader $settings) {}

    /** @param  list<RoleInfo>  $roles */
    public function requiresMfa(array $roles): bool
    {
        $extra = $this->settings->get('security', 'mfa_extra_roles');
        $extra = is_array($extra) ? $extra : [];
        foreach ($roles as $role) {
            if ($role->requiresMfa || in_array($role->code, $extra, true)) {
                return true;
            }
        }

        return false;
    }
}
