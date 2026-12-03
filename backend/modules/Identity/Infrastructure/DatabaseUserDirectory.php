<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\UserDirectory;

final class DatabaseUserDirectory implements UserDirectory
{
    public function displayNames(array $ulids): array
    {
        if ($ulids === []) {
            return [];
        }

        /** @var array<string, string> */
        return DB::table('iam_users')->whereIn('ulid', array_values(array_unique($ulids)))->pluck('display_name', 'ulid')->all();
    }

    public function ulidForUsername(string $username): ?string
    {
        $ulid = DB::table('iam_users')->where('username', strtolower(trim($username)))->value('ulid');

        return is_string($ulid) ? $ulid : null;
    }

    public function withAnyPermission(array $permissions, bool $linkedToEmployee = false): array
    {
        if ($permissions === []) {
            return [];
        }
        $rows = DB::table('iam_users as u')
            ->where('u.status', 'active')
            ->when($linkedToEmployee, fn ($q) => $q->whereNotNull('u.employee_ulid'))
            ->whereExists(fn ($q) => $q->select(DB::raw(1))
                ->from('iam_user_roles as ur')
                ->join('iam_role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
                ->join('iam_permissions as p', 'p.id', '=', 'rp.permission_id')
                ->whereColumn('ur.user_id', 'u.id')
                ->whereIn('p.code', array_values($permissions)))
            ->orderBy('u.display_name')->orderBy('u.username')
            ->get(['u.ulid', 'u.username', 'u.display_name']);

        $users = [];
        foreach ($rows as $row) {
            $users[(string) $row->ulid] = ['username' => (string) $row->username, 'display_name' => (string) $row->display_name];
        }

        return $users;
    }

    public function employeeUlidFor(string $userUlid): ?string
    {
        $ulid = DB::table('iam_users')->where('ulid', $userUlid)->value('employee_ulid');

        return is_string($ulid) ? $ulid : null;
    }

    public function userUlidFor(string $employeeUlid): ?string
    {
        $ulid = DB::table('iam_users')->where('employee_ulid', $employeeUlid)->value('ulid');

        return is_string($ulid) ? $ulid : null;
    }

    public function emails(array $ulids): array
    {
        $emails = [];
        foreach (DB::table('iam_users')->whereIn('ulid', $ulids ?: [''])->whereNotNull('email_enc')->get(['ulid', 'email_enc']) as $row) {
            $emails[(string) $row->ulid] = Crypt::decryptString((string) $row->email_enc);
        }

        return $emails;
    }
}
