<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\SchemaLinter;
use Tests\Support\TestDatabase;

/** @return array<string, string> column => "COLUMN_TYPE|IS_NULLABLE|COLLATION" */
function spec06Columns(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT COLUMN_NAME AS c, COLUMN_TYPE AS t, IS_NULLABLE AS n, COLLATION_NAME AS k FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
        [TestDatabase::name(), $table],
    ))->mapWithKeys(fn ($r) => [$r->c => $r->t.'|'.$r->n.'|'.($r->k ?? '')])->all();
}

it('creates sys_privacy_notices as in 01b §6.1', function (): void {
    expect(spec06Columns('sys_privacy_notices'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'version' => 'int unsigned|NO|',
        'body_md' => 'text|NO|utf8mb4_0900_ai_ci',
        'published_at' => 'datetime(6)|NO|',
        'published_by' => 'char(26)|NO|ascii_bin',
    ]);

    DB::table('sys_privacy_notices')->insert(['version' => 1, 'body_md' => 'a', 'published_at' => '2026-12-01 00:00:00', 'published_by' => str_repeat('A', 26)]);
    expect(fn () => DB::table('sys_privacy_notices')->insert(['version' => 1, 'body_md' => 'b', 'published_at' => '2026-12-01 00:00:00', 'published_by' => str_repeat('A', 26)]))
        ->toThrow(QueryException::class);
});

it('creates prv_acknowledgments as in 01b §6.8 with a composite primary key', function (): void {
    expect(spec06Columns('prv_acknowledgments'))->toBe([
        'user_ulid' => 'char(26)|NO|ascii_bin',
        'notice_version' => 'int unsigned|NO|',
        'acknowledged_at' => 'datetime(6)|NO|',
        'ip' => 'varchar(45)|YES|ascii_bin',
    ]);

    $pk = collect(DB::connection('migrator')->select(
        "SELECT COLUMN_NAME AS c FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'prv_acknowledgments' AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY ORDINAL_POSITION",
        [TestDatabase::name()],
    ))->pluck('c')->all();
    expect($pk)->toBe(['user_ulid', 'notice_version']);
});

it('follows the database standard (schema lint)', function (): void {
    $violations = array_filter(
        app(SchemaLinter::class)->lint(TestDatabase::name()),
        fn ($v) => in_array($v->table, SchemaLinter::WRITE_ONCE_TABLES, true),
    );

    expect(array_map(fn ($v) => (string) $v, $violations))->toBe([]);
});

it('lets app_rw insert but never update or delete notices and acknowledgments', function (string $table, array $row): void {
    DB::table($table)->insert($row);

    expect(fn () => DB::update("UPDATE {$table} SET acknowledged_at = acknowledged_at"))->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1142))
        ->and(fn () => DB::delete("DELETE FROM {$table}"))->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1142));
})->with([
    'notices' => ['sys_privacy_notices', ['version' => 1, 'body_md' => 'a', 'published_at' => '2026-12-01 00:00:00', 'published_by' => str_repeat('A', 26)]],
    'acknowledgments' => ['prv_acknowledgments', ['user_ulid' => str_repeat('A', 26), 'notice_version' => 1, 'acknowledged_at' => '2026-12-01 00:00:00', 'ip' => '127.0.0.1']],
]);
