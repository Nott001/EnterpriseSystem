<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Support\SchemaLinter;
use Tests\Support\TestDatabase;

/** @return array<string, string> column => "COLUMN_TYPE|IS_NULLABLE|COLLATION" */
function spec07Columns(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT COLUMN_NAME AS c, COLUMN_TYPE AS t, IS_NULLABLE AS n, COLLATION_NAME AS k FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
        [TestDatabase::name(), $table],
    ))->mapWithKeys(fn ($r) => [$r->c => $r->t.'|'.$r->n.'|'.($r->k ?? '')])->all();
}

/** @return list<string> */
function spec07Indexes(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT INDEX_NAME AS i, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS c, MIN(NON_UNIQUE) AS nu FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? GROUP BY INDEX_NAME ORDER BY INDEX_NAME',
        [TestDatabase::name(), $table],
    ))->map(fn ($r) => ((int) $r->nu === 0 ? 'unique ' : '').$r->i.'('.$r->c.')')->all();
}

function spec07Department(string $code = 'OPS'): int
{
    return (int) DB::table('hr_departments')->insertGetId([
        'ulid' => str_pad($code, 26, '0'), 'code' => $code, 'name' => 'Operations', 'active' => 1,
        'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00',
    ]);
}

/** @param array<string, mixed> $overrides */
function spec07EmployeeRow(int $departmentId, int $positionId, array $overrides = []): array
{
    return array_merge([
        'ulid' => '01KB0EMP000000000000000001', 'employee_no' => 'EMP-2026-0001', 'first_name' => 'Ana', 'surname' => 'Reyes',
        'birthdate_enc' => 'x', 'sex' => 'female', 'civil_status' => 'single', 'department_id' => $departmentId,
        'position_id' => $positionId, 'employment_status' => 'regular', 'date_hired' => '2026-01-05', 'status' => 'active',
        'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00',
    ], $overrides);
}

it('creates hr_departments, hr_positions and hr_employee_sequences as in 01b §6.3', function (): void {
    expect(spec07Columns('hr_departments'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'code' => 'varchar(16)|NO|ascii_bin',
        'name' => 'varchar(100)|NO|utf8mb4_0900_ai_ci',
        'active' => 'tinyint(1)|NO|',
        'created_at' => 'datetime(6)|NO|',
        'updated_at' => 'datetime(6)|NO|',
    ])->and(spec07Columns('hr_positions'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'code' => 'varchar(16)|NO|ascii_bin',
        'title' => 'varchar(100)|NO|utf8mb4_0900_ai_ci',
        'department_id' => 'bigint unsigned|YES|',
        'active' => 'tinyint(1)|NO|',
        'created_at' => 'datetime(6)|NO|',
        'updated_at' => 'datetime(6)|NO|',
    ])->and(spec07Columns('hr_employee_sequences'))->toBe([
        'year' => 'smallint unsigned|NO|',
        'last_seq' => 'int unsigned|NO|',
    ]);
});

it('creates hr_employees as in 01b §6.3', function (): void {
    expect(spec07Columns('hr_employees'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'employee_no' => 'varchar(20)|NO|ascii_bin',
        'first_name' => 'varchar(100)|NO|utf8mb4_0900_ai_ci',
        'middle_name' => 'varchar(100)|YES|utf8mb4_0900_ai_ci',
        'surname' => 'varchar(100)|NO|utf8mb4_0900_ai_ci',
        'suffix' => 'varchar(10)|YES|utf8mb4_0900_ai_ci',
        'birthdate_enc' => 'text|NO|utf8mb4_0900_ai_ci',
        'sex' => 'varchar(32)|NO|ascii_bin',
        'civil_status' => 'varchar(32)|NO|ascii_bin',
        'dependents' => 'smallint unsigned|NO|',
        'contact_enc' => 'text|YES|utf8mb4_0900_ai_ci',
        'city' => 'varchar(100)|YES|utf8mb4_0900_ai_ci',
        'province' => 'varchar(100)|YES|utf8mb4_0900_ai_ci',
        'zip_code' => 'varchar(10)|YES|ascii_bin',
        'sss_enc' => 'text|YES|utf8mb4_0900_ai_ci',
        'sss_bidx' => 'char(64)|YES|ascii_bin',
        'tin_enc' => 'text|YES|utf8mb4_0900_ai_ci',
        'tin_bidx' => 'char(64)|YES|ascii_bin',
        'philhealth_enc' => 'text|YES|utf8mb4_0900_ai_ci',
        'pagibig_enc' => 'text|YES|utf8mb4_0900_ai_ci',
        'department_id' => 'bigint unsigned|NO|',
        'position_id' => 'bigint unsigned|NO|',
        'employment_status' => 'varchar(32)|NO|ascii_bin',
        'date_hired' => 'date|NO|',
        'date_separated' => 'date|YES|',
        'separation_reason' => 'varchar(255)|YES|utf8mb4_0900_ai_ci',
        'status' => 'varchar(32)|NO|ascii_bin',
        'blocked_at' => 'datetime(6)|YES|', // Spec 12, ADR 037 item 11
        'basic_rate_centavos' => 'bigint|NO|',
        'honorarium_rate_centavos' => 'bigint|NO|',
        'other_rate_centavos' => 'bigint|NO|',
        'default_basic_hours_x100' => 'int unsigned|NO|',
        'payroll_group' => 'varchar(32)|NO|ascii_bin',
        'bank_name' => 'varchar(100)|YES|utf8mb4_0900_ai_ci',
        'bank_account_enc' => 'text|YES|utf8mb4_0900_ai_ci',
        'emergency_enc' => 'text|YES|utf8mb4_0900_ai_ci',
        'education_enc' => 'text|YES|utf8mb4_0900_ai_ci',
        'photo_key' => 'varchar(255)|YES|utf8mb4_0900_ai_ci',
        'photo_consent_at' => 'datetime(6)|YES|',
        'created_by' => 'char(26)|YES|ascii_bin',
        'version' => 'int unsigned|NO|',
        'created_at' => 'datetime(6)|NO|',
        'updated_at' => 'datetime(6)|NO|',
    ])->and(spec07Indexes('hr_employees'))->toBe([
        'idx_hr_employees_department_id(department_id)',
        'idx_hr_employees_payroll_group_status(payroll_group,status)',
        'idx_hr_employees_position_id(position_id)',
        'idx_hr_employees_province_city(province,city)',
        'idx_hr_employees_status_department_id(status,department_id)',
        'idx_hr_employees_surname_first_name(surname,first_name)',
        'unique PRIMARY(id)',
        'unique uq_hr_employees_employee_no(employee_no)',
        'unique uq_hr_employees_sss_bidx(sss_bidx)',
        'unique uq_hr_employees_tin_bidx(tin_bidx)',
        'unique uq_hr_employees_ulid(ulid)',
    ]);
});

it('enforces the 01b checks on hr_employees', function (array $overrides): void {
    $department = spec07Department();
    $position = (int) DB::table('hr_positions')->insertGetId([
        'ulid' => '01KB0POS000000000000000001', 'code' => 'CLERK', 'title' => 'Clerk', 'department_id' => $department, 'active' => 1,
        'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00',
    ]);

    expect(fn () => DB::connection('migrator')->table('hr_employees')->insert(spec07EmployeeRow($department, $position, $overrides)))
        ->toThrow(QueryException::class);
})->with([
    'sex' => [['sex' => 'other']],
    'civil status' => [['civil_status' => 'divorced']],
    'dependents over 20' => [['dependents' => 21]],
    'employment status' => [['employment_status' => 'intern']],
    'separated before hired' => [['date_separated' => '2025-12-31']],
    'status' => [['status' => 'deleted']],
    'negative rate' => [['basic_rate_centavos' => -1]],
    'hours over 999.99' => [['default_basic_hours_x100' => 100000]],
    'photo without consent' => [['photo_key' => 'media/employees/x.jpg']],
]);

it('follows the database standard (schema lint)', function (): void {
    $violations = array_filter(
        app(SchemaLinter::class)->lint(TestDatabase::name()),
        fn ($v) => str_starts_with($v->table, 'hr_'),
    );

    expect(array_map(fn ($v) => (string) $v, $violations))->toBe([]);
});

it('never lets app_rw delete from an hr_ table', function (string $table): void {
    expect(fn () => DB::delete("DELETE FROM {$table}"))->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1142));
})->with(['hr_departments', 'hr_positions', 'hr_employee_sequences', 'hr_employees']);

it('encrypts with AES-256-GCM (CRY-03, ADR 028 item 1)', function (): void {
    $payload = json_decode(base64_decode(Crypt::encryptString('123456789'), true), true);

    expect(config('app.cipher'))->toBe('AES-256-GCM')
        ->and($payload['tag'] ?? '')->not->toBe('');
});
