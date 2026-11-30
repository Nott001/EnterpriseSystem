<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\SchemaLinter;
use Tests\Support\SchemaViolation;
use Tests\Support\TestDatabase;

// A throwaway schema per test run, so parallel runs never collide.
define('SCRATCH', TestDatabase::name().'_lint');

beforeEach(function (): void {
    $db = DB::connection('migrator');
    $db->statement('DROP DATABASE IF EXISTS '.SCRATCH);
    $db->statement('CREATE DATABASE '.SCRATCH.' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
});

afterEach(function (): void {
    DB::connection('migrator')->statement('DROP DATABASE IF EXISTS '.SCRATCH);
});

function scratch(string $sql): void
{
    DB::connection('migrator')->statement(str_replace('{s}', SCRATCH, $sql));
}

/** @return list<string> "table.column:RULE" */
function lintScratch(): array
{
    return array_map(
        fn (SchemaViolation $v): string => "{$v->table}.{$v->column}:{$v->rule}",
        SchemaLinter::lint(SCRATCH),
    );
}

it('flags each rule exactly where it is broken', function (string $ddl, string $expected): void {
    foreach (explode(';', $ddl) as $statement) {
        if (trim($statement) !== '') {
            scratch($statement);
        }
    }

    expect(lintScratch())->toContain($expected);
})->with([
    'missing prefix' => ['CREATE TABLE {s}.zz_misc (id BIGINT UNSIGNED PRIMARY KEY)', 'zz_misc.:BAD_PREFIX'],
    'float column' => ['CREATE TABLE {s}.aud_float (id BIGINT UNSIGNED PRIMARY KEY, amount FLOAT)', 'aud_float.amount:FORBIDDEN_TYPE'],
    'decimal column' => ['CREATE TABLE {s}.aud_dec (id BIGINT UNSIGNED PRIMARY KEY, amount DECIMAL(12,2))', 'aud_dec.amount:FORBIDDEN_TYPE'],
    'enum column' => ["CREATE TABLE {s}.aud_enum (id BIGINT UNSIGNED PRIMARY KEY, kind ENUM('a','b'))", 'aud_enum.kind:FORBIDDEN_TYPE'],
    'timestamp column' => ['CREATE TABLE {s}.aud_ts (id BIGINT UNSIGNED PRIMARY KEY, at TIMESTAMP NULL)', 'aud_ts.at:FORBIDDEN_TYPE'],
    'latin1 charset' => ['CREATE TABLE {s}.aud_latin (id BIGINT UNSIGNED PRIMARY KEY, name VARCHAR(10) CHARACTER SET latin1)', 'aud_latin.name:BAD_CHARSET'],
    'no primary key' => ['CREATE TABLE {s}.aud_nopk (x INT)', 'aud_nopk.:NO_PRIMARY_KEY'],
    'centavos not bigint' => ['CREATE TABLE {s}.aud_money (id BIGINT UNSIGNED PRIMARY KEY, total_centavos INT)', 'aud_money.total_centavos:CENTAVOS_NOT_BIGINT'],
    'ppm not int unsigned' => ['CREATE TABLE {s}.aud_rate (id BIGINT UNSIGNED PRIMARY KEY, vat_ppm BIGINT)', 'aud_rate.vat_ppm:PPM_NOT_INT_UNSIGNED'],
    'ulid wrong type' => ['CREATE TABLE {s}.aud_ulid (id BIGINT UNSIGNED PRIMARY KEY, ulid VARCHAR(26))', 'aud_ulid.ulid:ULID_NOT_CHAR26_ASCII_BIN'],
    'xref wrong collation' => ['CREATE TABLE {s}.aud_xref (id BIGINT UNSIGNED PRIMARY KEY, user_ulid CHAR(26))', 'aud_xref.user_ulid:ULID_NOT_CHAR26_ASCII_BIN'],
    'card number column' => ['CREATE TABLE {s}.aud_card (id BIGINT UNSIGNED PRIMARY KEY, card_number CHAR(16))', 'aud_card.card_number:FORBIDDEN_COLUMN_NAME'],
    'pan column' => ['CREATE TABLE {s}.aud_pan (id BIGINT UNSIGNED PRIMARY KEY, pan_hash CHAR(64))', 'aud_pan.pan_hash:FORBIDDEN_COLUMN_NAME'],
    'cvv column' => ['CREATE TABLE {s}.aud_cvv (id BIGINT UNSIGNED PRIMARY KEY, cvv2 CHAR(4))', 'aud_cvv.cvv2:FORBIDDEN_COLUMN_NAME'],
    'password column' => ['CREATE TABLE {s}.aud_pw (id BIGINT UNSIGNED PRIMARY KEY, password VARCHAR(100))', 'aud_pw.password:FORBIDDEN_COLUMN_NAME'],
    'password flag that is not boolean' => ['CREATE TABLE {s}.aud_pwf (id BIGINT UNSIGNED PRIMARY KEY, must_change_password VARCHAR(100))', 'aud_pwf.must_change_password:FORBIDDEN_COLUMN_NAME'],
    'indexed encrypted column' => ['CREATE TABLE {s}.aud_enc (id BIGINT UNSIGNED PRIMARY KEY, tin_enc TEXT, INDEX idx_enc (tin_enc(10)))', 'aud_enc.tin_enc:ENC_INDEXED'],
    'cross-module foreign key' => [
        'CREATE TABLE {s}.aud_parent (id BIGINT UNSIGNED PRIMARY KEY);'
        .'CREATE TABLE {s}.hr_child (id BIGINT UNSIGNED PRIMARY KEY, parent_id BIGINT UNSIGNED, INDEX (parent_id), FOREIGN KEY (parent_id) REFERENCES {s}.aud_parent(id))',
        'hr_child.parent_id:CROSS_MODULE_FK',
    ],
    'card data in pos_payments' => [
        'CREATE TABLE {s}.pos_payments (id BIGINT UNSIGNED PRIMARY KEY, sale_id BIGINT UNSIGNED, expiry CHAR(4))',
        'pos_payments.expiry:PCI_PAYMENTS_COLUMN',
    ],
]);

it('accepts columns that follow the standard', function (): void {
    scratch('CREATE TABLE {s}.aud_good (id BIGINT UNSIGNED PRIMARY KEY, ulid CHAR(26) CHARACTER SET ascii COLLATE ascii_bin, '
        .'total_centavos BIGINT, vat_ppm INT UNSIGNED, company_name VARCHAR(100), password_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin, '
        .'occurred_at DATETIME(6), tin_enc TEXT, must_change_password TINYINT(1))');

    expect(lintScratch())->toBe([]);
});
