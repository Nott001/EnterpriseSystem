<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Users;

use Illuminate\Http\JsonResponse;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;

/** GET /roles: the read-only role and permission matrix (spec 05 §2). */
final class RolesController
{
    public function index(RoleRepository $roles): JsonResponse
    {
        $permissions = $roles->permissionsByRole();

        return new JsonResponse(['data' => array_map(fn (object $r) => [
            'code' => $r->code,
            'name' => $r->name,
            'is_privileged' => (bool) $r->is_privileged,
            'requires_mfa' => (bool) $r->requires_mfa,
            'permissions' => $permissions[$r->code] ?? [],
        ], $roles->all())]);
    }
}
