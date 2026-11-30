<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature\Users\Support;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;

final class Fixtures
{
    /** @return list<string> */
    public static function roleCodesOf(int $userId): array
    {
        return array_map(fn ($r) => $r->code, app(RoleRepository::class)->rolesOf($userId));
    }

    /**
     * A valid POST /users body.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function newUserBody(array $overrides = []): array
    {
        return array_merge([
            'username' => 'ana.cruz',
            'display_name' => 'Ana Cruz',
            'email' => 'ana@example.test',
            'roles' => ['CASHIER'],
            'status' => 'active',
            'must_change_password' => true,
            'initial_password' => 'reset_link',
        ], $overrides);
    }

    public static function auditCount(string $action, string $subjectUlid): int
    {
        return DB::table('aud_logs')->where('action', $action)->where('subject_ulid', $subjectUlid)->count();
    }
}
