<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\SchemaLinter;
use Tests\Support\TestDatabase;

pest()->group('control:AUTH-01', 'control:CRY-03');

const IAM_TABLES = [
    'iam_users', 'iam_roles', 'iam_permissions', 'iam_role_permissions', 'iam_user_roles',
    'iam_mfa', 'iam_recovery_codes', 'iam_password_resets', 'iam_login_attempts', 'iam_trusted_devices',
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

it('creates the ten iam tables', function (): void {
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

it('refuses app_rw a user delete: accounts are disabled, not deleted (01b rule 3)', function (): void {
    $userId = DB::table('iam_users')->insertGetId(iamUserRow());

    expect(fn () => DB::table('iam_users')->where('id', $userId)->delete())
        ->toThrow(fn (QueryException $e) => expect($e->getMessage())->toContain('DELETE command denied'));
});

it('declares cascading foreign keys so an administrative delete leaves no orphans', function (): void {
    $rules = collect(DB::connection('migrator')->select(
        "SELECT TABLE_NAME AS t, DELETE_RULE AS r FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = ? AND REFERENCED_TABLE_NAME = 'iam_users'",
        [TestDatabase::name()],
    ))->mapWithKeys(fn (object $row) => [(string) $row->t => (string) $row->r])->sortKeys()->all();

    expect($rules)->toBe([
        'iam_mfa' => 'CASCADE', 'iam_password_resets' => 'CASCADE',
        'iam_recovery_codes' => 'CASCADE', 'iam_trusted_devices' => 'CASCADE', 'iam_user_roles' => 'CASCADE',
    ]);
});

it('indexes iam_login_attempts by time so the nightly purge does not scan the table', function (): void {
    $index = DB::connection('migrator')->select(
        "SELECT COLUMN_NAME AS c FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'iam_login_attempts' AND INDEX_NAME = 'idx_iam_login_attempts_attempted_at'",
        [TestDatabase::name()],
    );

    expect(array_map(fn (object $r) => $r->c, $index))->toBe(['attempted_at']);
});
