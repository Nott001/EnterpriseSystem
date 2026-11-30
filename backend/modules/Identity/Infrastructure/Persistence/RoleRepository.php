<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Domain\Roles\RoleInfo;
use Modules\Shared\Domain\Clock;

/** Reads roles and permissions; writes only user role assignments (roles themselves are seeded, AC-02). */
final readonly class RoleRepository
{
    public function __construct(private Clock $clock) {}

    /** @return list<object{id:int, code:string, name:string, is_privileged:int, requires_mfa:int}> */
    public function all(): array
    {
        /** @var list<object{id:int, code:string, name:string, is_privileged:int, requires_mfa:int}> */
        return array_values(DB::table('iam_roles')->orderBy('id')->get()->all());
    }

    /**
     * @param  list<string>  $codes
     * @return list<RoleInfo>
     */
    public function infoByCodes(array $codes): array
    {
        return array_values(DB::table('iam_roles')->whereIn('code', $codes)->orderBy('code')->get()
            ->map(fn (object $r) => new RoleInfo((string) $r->code, (bool) $r->is_privileged, (bool) $r->requires_mfa))
            ->all());
    }

    /** @return array<string, int> code => id */
    public function idsByCode(): array
    {
        /** @var array<string, int> */
        return DB::table('iam_roles')->pluck('id', 'code')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<RoleInfo> */
    public function rolesOf(int $userId): array
    {
        return array_values(DB::table('iam_user_roles as ur')
            ->join('iam_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->orderBy('r.code')
            ->get(['r.code', 'r.is_privileged', 'r.requires_mfa'])
            ->map(fn (object $r) => new RoleInfo((string) $r->code, (bool) $r->is_privileged, (bool) $r->requires_mfa))
            ->all());
    }

    /** @return list<string> sorted permission codes */
    public function permissionsOf(int $userId): array
    {
        /** @var list<string> */
        return DB::table('iam_user_roles as ur')
            ->join('iam_role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('iam_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.user_id', $userId)
            ->distinct()->orderBy('p.code')->pluck('p.code')->all();
    }

    /** @return array<string, list<string>> role code => permission codes */
    public function permissionsByRole(): array
    {
        $map = [];
        foreach (DB::table('iam_role_permissions as rp')
            ->join('iam_roles as r', 'r.id', '=', 'rp.role_id')
            ->join('iam_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->orderBy('p.code')->get(['r.code as role', 'p.code as permission']) as $row) {
            $map[(string) $row->role][] = (string) $row->permission;
        }

        return $map;
    }

    /**
     * Replaces the user's roles. Kept assignments keep their original grant details.
     *
     * @param  list<string>  $roleCodes
     */
    public function setRoles(int $userId, array $roleCodes, ?string $grantedBy, ?string $reason): void
    {
        $ids = $this->idsByCode();
        $wanted = array_values(array_unique(array_map(fn (string $c) => $ids[$c] ?? throw new \InvalidArgumentException("Unknown role {$c}."), $roleCodes)));

        DB::table('iam_user_roles')->where('user_id', $userId)->whereNotIn('role_id', $wanted === [] ? [0] : $wanted)->delete();
        $existing = DB::table('iam_user_roles')->where('user_id', $userId)->pluck('role_id')->map(fn ($v) => (int) $v)->all();
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        $rows = [];
        foreach (array_diff($wanted, $existing) as $roleId) {
            $rows[] = ['user_id' => $userId, 'role_id' => $roleId, 'granted_by' => $grantedBy, 'granted_at' => $now, 'reason' => $reason];
        }
        if ($rows !== []) {
            DB::table('iam_user_roles')->insert($rows);
        }
    }
}
