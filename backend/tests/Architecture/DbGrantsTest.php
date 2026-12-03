<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\SchemaLinter;
use Tests\Support\TestDatabase;

// The application connection (default "mysql") is app_rw (ADR 014, 01b §7, LOG-01).

function auditRow(): array
{
    return [
        'ulid' => '01JD5Z8Q3N4M6P7R8S9T0V1W2X',
        'occurred_at' => '2026-11-30 00:00:00.000000',
        'action' => 'test.grants',
        'outcome' => 'success',
        'prev_hash' => str_repeat('0', 64),
        'hash' => str_repeat('a', 64),
    ];
}

it('connects as app_rw', function (): void {
    expect(DB::selectOne('SELECT CURRENT_USER() AS u')->u)->toStartWith('app_rw@');
});

it('lets app_rw insert and read audit rows', function (): void {
    DB::table('aud_logs')->insert(auditRow());

    expect(DB::table('aud_logs')->where('action', 'test.grants')->count())->toBe(1);
});

it('denies app_rw UPDATE on aud_logs', function (): void {
    expect(fn () => DB::update('UPDATE aud_logs SET reason = ? WHERE id = ?', ['x', 1]))
        ->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1142));
});

it('denies app_rw DELETE on aud_logs', function (): void {
    expect(fn () => DB::delete('DELETE FROM aud_logs WHERE id = ?', [1]))
        ->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1142));
});

it('lets app_rw advance the audit chain head', function (): void {
    expect(DB::update('UPDATE aud_chain_head SET last_log_id = last_log_id WHERE id = 1'))->toBeInt();
});

it('grants app_rw UPDATE on every table that is not append-only', function (): void {
    $tables = collect(DB::connection('migrator')->select(
        "SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'",
        [TestDatabase::name()],
    ))->pluck('t')
        ->reject(fn (string $t) => in_array($t, SchemaLinter::APPEND_ONLY_TABLES, true)
            || in_array($t, SchemaLinter::REFERENCE_TABLES, true)
            || in_array($t, SchemaLinter::PURGE_ONLY_TABLES, true)
            || in_array($t, SchemaLinter::WRITE_ONCE_TABLES, true)
            || $t === 'migrations')
        ->values();

    $updatable = collect(DB::select(
        "SELECT TABLE_NAME AS t FROM information_schema.TABLE_PRIVILEGES WHERE TABLE_SCHEMA = ? AND PRIVILEGE_TYPE = 'UPDATE'",
        [TestDatabase::name()],
    ))->pluck('t');

    expect($tables->diff($updatable)->values()->all())->toBe([]);
});

it('never grants app_rw UPDATE or DELETE on an append-only table', function (): void {
    $rows = DB::select(
        "SELECT TABLE_NAME AS t, PRIVILEGE_TYPE AS p FROM information_schema.TABLE_PRIVILEGES WHERE TABLE_SCHEMA = ? AND PRIVILEGE_TYPE IN ('UPDATE','DELETE')",
        [TestDatabase::name()],
    );
    $bad = collect($rows)->filter(fn ($r) => in_array($r->t, SchemaLinter::APPEND_ONLY_TABLES, true)
        || in_array($r->t, SchemaLinter::WRITE_ONCE_TABLES, true))->all();

    expect($bad)->toBe([]);
});

it('never grants app_rw UPDATE or DELETE on a reference table seeded by the migrator (AC-02)', function (): void {
    $rows = DB::select(
        "SELECT TABLE_NAME AS t FROM information_schema.TABLE_PRIVILEGES WHERE TABLE_SCHEMA = ? AND PRIVILEGE_TYPE IN ('UPDATE','DELETE')",
        [TestDatabase::name()],
    );

    expect(collect($rows)->pluck('t')->intersect(SchemaLinter::REFERENCE_TABLES)->values()->all())->toBe([]);
});

it('denies app_rw UPDATE on roles and on login attempts', function (string $sql): void {
    expect(fn () => DB::update($sql))
        ->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1142));
})->with([
    'roles' => "UPDATE iam_roles SET name = 'x' WHERE id = 0",
    'login attempts' => 'UPDATE iam_login_attempts SET succeeded = 1 WHERE id = 0',
]);

it('hides secrets from app_readonly', function (string $sql): void {
    expect(fn () => DB::connection('readonly')->select($sql))
        ->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBeIn([1142, 1143]));
})->with([
    'password hash' => 'SELECT password_hash FROM iam_users',
    'email ciphertext' => 'SELECT email_enc FROM iam_users',
    'MFA secret' => 'SELECT secret_enc FROM iam_mfa',
    'recovery code hash' => 'SELECT code_hash FROM iam_recovery_codes',
    'reset token hash' => 'SELECT token_hash FROM iam_password_resets',
    'trusted device token hash' => 'SELECT token_hash FROM iam_trusted_devices',
    'employee TIN ciphertext' => 'SELECT tin_enc FROM hr_employees',
    'employee TIN blind index' => 'SELECT tin_bidx FROM hr_employees',
    'employee civil status (SPI)' => 'SELECT civil_status FROM hr_employees',
    'employee photo key' => 'SELECT photo_key FROM hr_employees',
]);

it('never grants app_rw DELETE on a business table whose rows are disabled, not deleted (01b rule 3)', function (): void {
    $rows = DB::select(
        "SELECT TABLE_NAME AS t FROM information_schema.TABLE_PRIVILEGES WHERE TABLE_SCHEMA = ? AND PRIVILEGE_TYPE = 'DELETE'",
        [TestDatabase::name()],
    );

    expect(collect($rows)->pluck('t')->intersect(SchemaLinter::NO_DELETE_TABLES)->values()->all())->toBe([]);
});
