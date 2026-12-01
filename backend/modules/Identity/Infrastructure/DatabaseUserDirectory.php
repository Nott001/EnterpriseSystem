<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure;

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
}
