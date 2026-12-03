<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\AccessReviewSource;

/** Access review rows from iam_ tables: roles, distinct permissions through roles, MFA, last login and last grant. */
final class DatabaseAccessReviewSource implements AccessReviewSource
{
    public function snapshot(): array
    {
        $users = DB::table('iam_users as u')->leftJoin('iam_mfa as m', 'm.user_id', '=', 'u.id')->orderBy('u.username')
            ->get(['u.id', 'u.ulid', 'u.username', 'u.display_name', 'u.status', 'u.last_login_at', 'u.employee_ulid', 'm.confirmed_at']);
        $roles = DB::table('iam_user_roles as ur')->join('iam_roles as r', 'r.id', '=', 'ur.role_id')->orderBy('r.code')
            ->get(['ur.user_id', 'r.code', 'r.is_privileged', 'ur.granted_at'])->groupBy('user_id');
        $permissions = DB::table('iam_user_roles as ur')->join('iam_role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->groupBy('ur.user_id')->selectRaw('ur.user_id, COUNT(DISTINCT rp.permission_id) AS n')->pluck('n', 'user_id');

        return array_values($users->map(function ($u) use ($roles, $permissions): array {
            $held = $roles[$u->id] ?? collect();
            $lastGrant = $held->max('granted_at');

            return [
                'user_ulid' => (string) $u->ulid, 'username' => (string) $u->username, 'display_name' => (string) $u->display_name,
                'status' => (string) $u->status, 'roles' => array_values($held->pluck('code')->map(fn ($c) => (string) $c)->all()),
                'permission_count' => (int) ($permissions[$u->id] ?? 0), 'privileged' => $held->contains(fn ($r) => (bool) $r->is_privileged),
                'mfa_enrolled' => $u->confirmed_at !== null, 'last_login_at' => self::iso($u->last_login_at),
                'employee_ulid' => $u->employee_ulid === null ? null : (string) $u->employee_ulid, 'last_role_change_at' => self::iso($lastGrant),
            ];
        })->all());
    }

    private static function iso(mixed $utc): ?string
    {
        return $utc === null ? null : (new \DateTimeImmutable((string) $utc, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
    }
}
