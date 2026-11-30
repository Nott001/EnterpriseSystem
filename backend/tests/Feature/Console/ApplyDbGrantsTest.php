<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestDatabase;

// grants.sql is the whole truth: a privilege removed from the file must also disappear from the database.
// Found in the Spec 05 database review, when removing app_rw's DELETE on iam_users left it in place.

function grantsAdmin(): Connection
{
    config(['database.connections.grants_admin' => array_merge(
        (array) config('database.connections.migrator'),
        ['username' => config('database.admin.username'), 'password' => config('database.admin.password'), 'database' => TestDatabase::name()],
    )]);

    return DB::connection('grants_admin');
}

afterEach(fn () => DB::purge('grants_admin'));

it('revokes table and column privileges that grants.sql no longer gives', function (): void {
    $db = TestDatabase::name();
    grantsAdmin()->unprepared("GRANT DELETE ON `{$db}`.`iam_roles` TO 'app_rw'@'%'");
    grantsAdmin()->unprepared("GRANT SELECT (`password_hash`) ON `{$db}`.`iam_users` TO 'app_readonly'@'%'");

    $this->artisan('db:grants', ['--database' => $db])->assertSuccessful();

    $table = grantsAdmin()->select(
        "SELECT 1 FROM information_schema.TABLE_PRIVILEGES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'iam_roles' AND PRIVILEGE_TYPE = 'DELETE' AND GRANTEE = ?",
        [$db, "'app_rw'@'%'"],
    );
    $column = grantsAdmin()->select(
        "SELECT 1 FROM information_schema.COLUMN_PRIVILEGES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'iam_users' AND COLUMN_NAME = 'password_hash' AND GRANTEE = ?",
        [$db, "'app_readonly'@'%'"],
    );
    expect($table)->toBe([])->and($column)->toBe([]);
});

it('keeps every privilege grants.sql gives', function (): void {
    $db = TestDatabase::name();
    $this->artisan('db:grants', ['--database' => $db])->assertSuccessful();

    $update = grantsAdmin()->select(
        "SELECT 1 FROM information_schema.TABLE_PRIVILEGES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'iam_users' AND PRIVILEGE_TYPE = 'UPDATE' AND GRANTEE = ?",
        [$db, "'app_rw'@'%'"],
    );
    $readonly = grantsAdmin()->select(
        "SELECT 1 FROM information_schema.COLUMN_PRIVILEGES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'iam_users' AND COLUMN_NAME = 'username' AND GRANTEE = ?",
        [$db, "'app_readonly'@'%'"],
    );
    expect($update)->not->toBe([])->and($readonly)->not->toBe([]);
});
