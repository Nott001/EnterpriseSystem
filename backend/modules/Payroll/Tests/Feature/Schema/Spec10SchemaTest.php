<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestDatabase;

/** @return array<string, string> column => "COLUMN_TYPE|IS_NULLABLE|COLLATION" */
function spec10Columns(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT COLUMN_NAME AS c, COLUMN_TYPE AS t, IS_NULLABLE AS n, COLLATION_NAME AS k FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
        [TestDatabase::name(), $table],
    ))->mapWithKeys(fn ($r) => [$r->c => $r->t.'|'.$r->n.'|'.($r->k ?? '')])->all();
}

/** @return list<string> */
function spec10Indexes(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT INDEX_NAME AS i, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS c, MIN(NON_UNIQUE) AS nu FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? GROUP BY INDEX_NAME ORDER BY INDEX_NAME',
        [TestDatabase::name(), $table],
    ))->map(fn ($r) => ((int) $r->nu === 0 ? 'unique ' : '').$r->i.'('.$r->c.')')->all();
}

const SPEC10_NOW = '2026-12-01 00:00:00';
const SPEC10_ULID = '01JD5Z8Q3N4M6P7R8S9T0V1W2X';

function spec10Ulid(string $prefix): string
{
    return str_pad($prefix, 26, '0');
}

function spec10RuleSet(): int
{
    return (int) DB::table('pay_rule_sets')->insertGetId([
        'ulid' => spec10Ulid('RS'), 'code' => 'SCHEMA_TEST', 'version' => 1, 'name' => 'Schema test', 'definition' => '{}',
        'status' => 'active', 'effective_from' => '2025-01-01', 'created_by' => SPEC10_ULID,
        'created_at' => SPEC10_NOW, 'updated_at' => SPEC10_NOW,
    ]);
}

function spec10Period(string $code = '2026-11-A'): int
{
    return (int) DB::table('pay_periods')->insertGetId([
        'ulid' => spec10Ulid('PE'.$code), 'payroll_group' => 'SEMI_MONTHLY', 'code' => $code, 'start_date' => '2026-11-01',
        'end_date' => '2026-11-15', 'pay_date' => '2026-11-13', 'cutoff_index' => 1,
    ]);
}

function spec10Run(): int
{
    return (int) DB::table('pay_runs')->insertGetId([
        'ulid' => spec10Ulid('RU'), 'period_id' => spec10Period(), 'payroll_group' => 'SEMI_MONTHLY',
        'rule_set_id' => spec10RuleSet(), 'status' => 'draft', 'created_by' => SPEC10_ULID,
        'created_at' => SPEC10_NOW, 'updated_at' => SPEC10_NOW,
    ]);
}

function spec10Entry(int $runId): int
{
    return (int) DB::table('pay_entries')->insertGetId([
        'ulid' => spec10Ulid('EN'), 'run_id' => $runId, 'employee_ulid' => SPEC10_ULID, 'employee_no' => 'EMP-2026-0001',
        'employee_name' => 'Dela Cruz, Juan', 'department_name' => 'Sales', 'position_title' => 'Clerk',
        'status' => 'draft', 'edited_by' => '[]', 'created_at' => SPEC10_NOW, 'updated_at' => SPEC10_NOW,
    ]);
}

it('creates pay_rule_sets as in 01b §6.6', function (): void {
    expect(spec10Columns('pay_rule_sets'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'code' => 'varchar(32)|NO|ascii_bin',
        'version' => 'int unsigned|NO|',
        'name' => 'varchar(100)|NO|utf8mb4_0900_ai_ci',
        'definition' => 'json|NO|',
        'status' => 'varchar(32)|NO|ascii_bin',
        'effective_from' => 'date|YES|',
        'created_by' => 'char(26)|NO|ascii_bin',
        'activated_by' => 'char(26)|YES|ascii_bin',
        'activated_at' => 'datetime(6)|YES|',
        'row_version' => 'int unsigned|NO|',
        'created_at' => 'datetime(6)|NO|',
        'updated_at' => 'datetime(6)|NO|',
    ])->and(spec10Indexes('pay_rule_sets'))->toBe([
        'idx_pay_rule_sets_status_effective_from(status,effective_from)',
        'unique PRIMARY(id)',
        'unique uq_pay_rule_sets_code_version(code,version)',
        'unique uq_pay_rule_sets_ulid(ulid)',
    ]);
});

it('creates pay_periods as in 01b §6.6', function (): void {
    expect(spec10Columns('pay_periods'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'payroll_group' => 'varchar(32)|NO|ascii_bin',
        'code' => 'varchar(16)|NO|ascii_bin',
        'start_date' => 'date|NO|',
        'end_date' => 'date|NO|',
        'pay_date' => 'date|NO|',
        'cutoff_index' => 'tinyint unsigned|NO|',
    ])->and(spec10Indexes('pay_periods'))->toBe([
        'idx_pay_periods_payroll_group_start_date(payroll_group,start_date)',
        'unique PRIMARY(id)',
        'unique uq_pay_periods_payroll_group_code(payroll_group,code)',
        'unique uq_pay_periods_ulid(ulid)',
    ]);
});

it('creates pay_runs as in 01b §6.6', function (): void {
    expect(array_keys(spec10Columns('pay_runs')))->toBe([
        'id', 'ulid', 'period_id', 'payroll_group', 'rule_set_id', 'rule_set_override_reason', 'status', 'headcount',
        'gross_centavos', 'deductions_centavos', 'net_centavos', 'created_by', 'submitted_by', 'submitted_at',
        'approved_by', 'approved_at', 'rejected_reason', 'released_by', 'released_at', 'version', 'created_at', 'updated_at',
    ])->and(spec10Columns('pay_runs')['net_centavos'])->toBe('bigint|NO|')
        ->and(spec10Columns('pay_runs')['rejected_reason'])->toBe('varchar(500)|YES|utf8mb4_0900_ai_ci')
        ->and(spec10Indexes('pay_runs'))->toBe([
            'idx_pay_runs_rule_set_id(rule_set_id)',
            'idx_pay_runs_status(status)',
            'unique PRIMARY(id)',
            'unique uq_pay_runs_period_id(period_id)',
            'unique uq_pay_runs_ulid(ulid)',
        ]);
});

it('creates pay_entries as in 01b §6.6', function (): void {
    $columns = spec10Columns('pay_entries');
    expect(array_keys($columns))->toBe([
        'id', 'ulid', 'run_id', 'employee_ulid', 'employee_no', 'employee_name', 'department_name', 'position_title',
        'basic_rate_centavos', 'basic_hours_x100', 'honorarium_rate_centavos', 'honorarium_hours_x100',
        'other_rate_centavos', 'other_hours_x100', 'gross_centavos', 'sss_centavos', 'philhealth_centavos',
        'pagibig_centavos', 'taxable_centavos', 'tax_centavos', 'loans_centavos', 'other_deductions_centavos',
        'total_deductions_centavos', 'net_centavos', 'status', 'warnings', 'edited_by', 'version', 'created_at', 'updated_at',
    ])->and($columns['employee_name'])->toBe('varchar(200)|NO|utf8mb4_0900_ai_ci')
        ->and($columns['basic_hours_x100'])->toBe('int unsigned|NO|')
        ->and($columns['warnings'])->toBe('json|YES|')
        ->and($columns['edited_by'])->toBe('json|NO|')
        ->and(spec10Indexes('pay_entries'))->toBe([
            'idx_pay_entries_employee_ulid(employee_ulid)',
            'unique PRIMARY(id)',
            'unique uq_pay_entries_run_id_employee_ulid(run_id,employee_ulid)',
            'unique uq_pay_entries_ulid(ulid)',
        ]);
});

it('creates pay_entry_lines as in 01b §6.6', function (): void {
    expect(spec10Columns('pay_entry_lines'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'entry_id' => 'bigint unsigned|NO|',
        'kind' => 'varchar(32)|NO|ascii_bin',
        'code' => 'varchar(32)|NO|ascii_bin',
        'label' => 'varchar(100)|NO|utf8mb4_0900_ai_ci',
        'quantity_x100' => 'int unsigned|YES|',
        'rate_centavos' => 'bigint|YES|',
        'amount_centavos' => 'bigint|NO|',
        'loan_id' => 'bigint unsigned|YES|',
        'reference_entry_ulid' => 'char(26)|YES|ascii_bin',
        'note' => 'varchar(255)|YES|utf8mb4_0900_ai_ci',
        'sort' => 'smallint unsigned|NO|',
    ])->and(spec10Indexes('pay_entry_lines'))->toBe([
        'idx_pay_entry_lines_entry_id_sort(entry_id,sort)',
        'idx_pay_entry_lines_loan_id(loan_id)',
        'unique PRIMARY(id)',
    ]);
});

it('creates pay_loans, pay_loan_ledger and pay_payslips as in 01b §6.6', function (): void {
    expect(array_keys(spec10Columns('pay_loans')))->toBe([
        'id', 'ulid', 'employee_ulid', 'type', 'principal_centavos', 'amortization_centavos', 'balance_centavos',
        'start_period_id', 'status', 'created_by', 'version', 'created_at', 'updated_at',
    ])->and(spec10Indexes('pay_loans'))->toBe([
        'idx_pay_loans_employee_ulid_status(employee_ulid,status)',
        'idx_pay_loans_start_period_id(start_period_id)',
        'unique PRIMARY(id)',
        'unique uq_pay_loans_ulid(ulid)',
    ])->and(spec10Columns('pay_loan_ledger'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'loan_id' => 'bigint unsigned|NO|',
        'entry_id' => 'bigint unsigned|NO|',
        'amount_centavos' => 'bigint|NO|',
        'balance_after_centavos' => 'bigint|NO|',
        'posted_at' => 'datetime(6)|NO|',
    ])->and(spec10Indexes('pay_loan_ledger'))->toBe([
        'idx_pay_loan_ledger_entry_id(entry_id)',
        'unique PRIMARY(id)',
        'unique uq_pay_loan_ledger_loan_id_entry_id(loan_id,entry_id)',
    ])->and(spec10Columns('pay_payslips'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'entry_id' => 'bigint unsigned|NO|',
        'payslip_no' => 'varchar(48)|NO|ascii_bin',
        'employee_ulid' => 'char(26)|NO|ascii_bin',
        'published_at' => 'datetime(6)|NO|',
    ])->and(spec10Indexes('pay_payslips'))->toBe([
        'idx_pay_payslips_employee_ulid_published_at(employee_ulid,published_at)',
        'unique PRIMARY(id)',
        'unique uq_pay_payslips_entry_id(entry_id)',
        'unique uq_pay_payslips_payslip_no(payslip_no)',
        'unique uq_pay_payslips_ulid(ulid)',
    ]);
});

it('allows one regular run per period', function (): void {
    $run = spec10Run();
    $period = (int) DB::table('pay_runs')->where('id', $run)->value('period_id');

    expect(fn () => DB::table('pay_runs')->insert([
        'ulid' => spec10Ulid('RV'), 'period_id' => $period, 'payroll_group' => 'SEMI_MONTHLY',
        'rule_set_id' => DB::table('pay_rule_sets')->value('id'), 'status' => 'draft', 'created_by' => SPEC10_ULID,
        'created_at' => SPEC10_NOW, 'updated_at' => SPEC10_NOW,
    ]))->toThrow(QueryException::class);
});

it('rejects bad values through CHECK constraints', function (string $table, array $change): void {
    $run = spec10Run();
    $entry = spec10Entry($run);
    $ids = ['pay_runs' => $run, 'pay_entries' => $entry, 'pay_periods' => DB::table('pay_periods')->value('id'),
        'pay_rule_sets' => DB::table('pay_rule_sets')->value('id')];

    expect(fn () => DB::table($table)->where('id', $ids[$table])->update($change))->toThrow(QueryException::class);
})->with([
    'unknown run status' => ['pay_runs', ['status' => 'paid']],
    'negative run gross' => ['pay_runs', ['gross_centavos' => -1]],
    'unknown entry status' => ['pay_entries', ['status' => 'ok']],
    'negative entry tax' => ['pay_entries', ['tax_centavos' => -1]],
    'hours above 999.99' => ['pay_entries', ['basic_hours_x100' => 100000]],
    'cut-off 3' => ['pay_periods', ['cutoff_index' => 3]],
    'end before start' => ['pay_periods', ['end_date' => '2026-10-31']],
    'active without effective date' => ['pay_rule_sets', ['effective_from' => null]],
]);

it('allows a negative net on a run and an entry (NET_NEGATIVE is a domain error, not a schema rule)', function (): void {
    $run = spec10Run();
    $entry = spec10Entry($run);

    DB::table('pay_entries')->where('id', $entry)->update(['net_centavos' => -5]);

    expect((int) DB::table('pay_entries')->where('id', $entry)->value('net_centavos'))->toBe(-5);
});

it('cascades an entry\'s lines with the entry and keeps one ledger row per loan and entry', function (): void {
    $run = spec10Run();
    $entry = spec10Entry($run);
    $period = (int) DB::table('pay_periods')->value('id');
    $loan = (int) DB::table('pay_loans')->insertGetId([
        'ulid' => spec10Ulid('LO'), 'employee_ulid' => SPEC10_ULID, 'type' => 'salary_loan', 'principal_centavos' => 100,
        'amortization_centavos' => 50, 'balance_centavos' => 100, 'start_period_id' => $period, 'status' => 'active',
        'created_by' => SPEC10_ULID, 'created_at' => SPEC10_NOW, 'updated_at' => SPEC10_NOW,
    ]);
    DB::table('pay_entry_lines')->insert(['entry_id' => $entry, 'kind' => 'earning', 'code' => 'BASIC', 'label' => 'Basic',
        'amount_centavos' => 100, 'sort' => 1]);
    $ledger = ['loan_id' => $loan, 'entry_id' => $entry, 'amount_centavos' => 50, 'balance_after_centavos' => 50, 'posted_at' => SPEC10_NOW];
    DB::table('pay_loan_ledger')->insert($ledger);

    expect(fn () => DB::table('pay_loan_ledger')->insert($ledger))->toThrow(QueryException::class);

    $rules = collect(DB::connection('migrator')->select(
        'SELECT CONSTRAINT_NAME AS n, DELETE_RULE AS r FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = ?',
        [TestDatabase::name(), 'pay_entry_lines'],
    ))->mapWithKeys(fn ($r) => [$r->n => $r->r])->all();

    expect($rules)->toBe(['fk_pay_entry_lines_entry' => 'CASCADE', 'fk_pay_entry_lines_loan' => 'RESTRICT']);
});
