<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\SchemaLinter;
use Tests\Support\TestDatabase;

const IAM_TABLES = [
    'iam_users', 'iam_roles', 'iam_permissions', 'iam_role_permissions', 'iam_user_roles',
    'iam_mfa', 'iam_recovery_codes', 'iam_password_resets', 'iam_login_attempts',
];

/** @param array<string, mixed> $overrides */
function iamUserRow(array $overrides = []): array
{
    return array_merge([
        'ulid' => '01JD5Z8Q3N4M6P7R8S9T0V1W2X',
        'username' => 'ana.cruz',
        'display_name' => 'Ana Cruz',
        'password_hash' => '$argon2id$synthetic',
        'status' => 'active',
        'must_change_password' => 1,
        'failed_attempts' => 0,
        'version' => 1,
        'created_at' => '2026-11-30 00:00:00.000000',
        'updated_at' => '2026-11-30 00:00:00.000000',
    ], $overrides);
}

it('creates the nine iam tables', function (): void {
    $tables = collect(DB::connection('migrator')->select(
        "SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'iam\\_%'",
        [TestDatabase::name()],
    ))->pluck('t')->sort()->values()->all();

    expect($tables)->toBe(collect(IAM_TABLES)->sort()->values()->all());
});

it('follows the database standard (schema lint)', function (): void {
    $violations = array_filter(
        app(SchemaLinter::class)->lint(TestDatabase::name()),
        fn ($v) => str_starts_with($v->table, 'iam_'),
    );

    expect(array_map(fn ($v) => (string) $v, $violations))->toBe([]);
});

it('keeps usernames unique', function (): void {
    DB::table('iam_users')->insert(iamUserRow());

    expect(fn () => DB::table('iam_users')->insert(iamUserRow(['ulid' => '01JD5Z8Q3N4M6P7R8S9T0V1W2Y'])))
        ->toThrow(QueryException::class);
});

it('allows only active and disabled as status', function (): void {
    expect(fn () => DB::table('iam_users')->insert(iamUserRow(['status' => 'deleted'])))
        ->toThrow(fn (QueryException $e) => expect($e->getMessage())->toContain('chk_iam_users_status'));
});

it('cascades a user delete to roles, MFA, recovery codes and reset tokens', function (): void {
    $userId = DB::table('iam_users')->insertGetId(iamUserRow());
    $roleId = DB::table('iam_roles')->where('code', 'EMPLOYEE')->value('id');
    DB::table('iam_user_roles')->insert(['user_id' => $userId, 'role_id' => $roleId, 'granted_at' => '2026-11-30 00:00:00.000000']);
    DB::table('iam_mfa')->insert(['user_id' => $userId, 'secret_enc' => 'cipher']);
    DB::table('iam_recovery_codes')->insert(['user_id' => $userId, 'code_hash' => '$argon2id$synthetic']);
    DB::table('iam_password_resets')->insert([
        'user_id' => $userId, 'token_hash' => str_repeat('a', 64),
        'expires_at' => '2026-11-30 01:00:00.000000', 'created_at' => '2026-11-30 00:00:00.000000',
    ]);

    DB::table('iam_users')->where('id', $userId)->delete();

    foreach (['iam_user_roles', 'iam_mfa', 'iam_recovery_codes', 'iam_password_resets'] as $table) {
        expect(DB::table($table)->where('user_id', $userId)->count())->toBe(0, $table);
    }
});
