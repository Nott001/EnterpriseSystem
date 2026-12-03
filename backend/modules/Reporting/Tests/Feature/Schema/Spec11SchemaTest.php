<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestDatabase;

/** @return array<string, string> column => "COLUMN_TYPE|IS_NULLABLE|COLLATION" */
function spec11Columns(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT COLUMN_NAME AS c, COLUMN_TYPE AS t, IS_NULLABLE AS n, COLLATION_NAME AS k FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
        [TestDatabase::name(), $table],
    ))->mapWithKeys(fn ($r) => [$r->c => $r->t.'|'.$r->n.'|'.($r->k ?? '')])->all();
}

/** @return list<string> */
function spec11Indexes(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT INDEX_NAME AS i, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS c, MIN(NON_UNIQUE) AS nu FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? GROUP BY INDEX_NAME ORDER BY INDEX_NAME',
        [TestDatabase::name(), $table],
    ))->map(fn ($r) => ((int) $r->nu === 0 ? 'unique ' : '').$r->i.'('.$r->c.')')->all();
}

const S11_XREF = 'char(26)|NO|ascii_bin';
const S11_XREF_NULL = 'char(26)|YES|ascii_bin';
const S11_MONEY = 'bigint|NO|';
const S11_INT = 'int unsigned|NO|';
const S11_NAME100 = 'varchar(100)|NO|utf8mb4_0900_ai_ci';

it('creates rpt_processed_events as in 01b §6.7', function (): void {
    expect(spec11Columns('rpt_processed_events'))->toBe([
        'event_ulid' => S11_XREF,
        'listener' => 'varchar(64)|NO|ascii_bin',
        'processed_at' => 'datetime(6)|NO|',
    ])->and(spec11Indexes('rpt_processed_events'))->toBe(['unique PRIMARY(event_ulid,listener)']);
});

it('creates rpt_sales_daily as in 01b §6.7', function (): void {
    expect(spec11Columns('rpt_sales_daily'))->toBe([
        'date' => 'date|NO|', 'terminal_ulid' => S11_XREF, 'profile_ulid' => S11_XREF, 'cashier_user_ulid' => S11_XREF,
        'terminal_code' => 'varchar(16)|NO|ascii_bin', 'profile_name' => S11_NAME100, 'cashier_name' => S11_NAME100,
        'sale_count' => S11_INT, 'qty' => S11_INT, 'gross_centavos' => S11_MONEY, 'discount_centavos' => S11_MONEY,
        'net_centavos' => S11_MONEY, 'vatable_centavos' => S11_MONEY, 'vat_centavos' => S11_MONEY, 'vat_exempt_centavos' => S11_MONEY,
        'void_count' => S11_INT, 'void_centavos' => S11_MONEY, 'refund_count' => S11_INT, 'refund_centavos' => S11_MONEY,
    ])->and(spec11Indexes('rpt_sales_daily'))->toBe([
        'idx_rpt_sales_daily_cashier_user_ulid_date(cashier_user_ulid,date)',
        'idx_rpt_sales_daily_profile_ulid_date(profile_ulid,date)',
        'unique PRIMARY(date,terminal_ulid,profile_ulid,cashier_user_ulid)',
    ]);
});

it('creates rpt_sales_product_daily as in 01b §6.7', function (): void {
    expect(spec11Columns('rpt_sales_product_daily'))->toBe([
        'date' => 'date|NO|', 'terminal_ulid' => S11_XREF, 'profile_ulid' => S11_XREF, 'product_ulid' => S11_XREF, 'sku' => 'varchar(40)|NO|ascii_bin',
        'name' => 'varchar(150)|NO|utf8mb4_0900_ai_ci', 'page_name' => 'varchar(64)|YES|utf8mb4_0900_ai_ci',
        'qty' => S11_INT, 'gross_centavos' => S11_MONEY, 'discount_centavos' => S11_MONEY, 'net_centavos' => S11_MONEY,
        'refund_qty' => S11_INT, 'refund_centavos' => S11_MONEY,
    ])->and(spec11Indexes('rpt_sales_product_daily'))->toBe([
        'idx_rpt_sales_product_daily_product_ulid_date(product_ulid,date)',
        'unique PRIMARY(date,terminal_ulid,profile_ulid,product_ulid)',
    ]);
});

it('creates the discount and payment projections as in 01b §6.7', function (): void {
    expect(spec11Columns('rpt_sales_discount_daily'))->toBe([
        'date' => 'date|NO|', 'terminal_ulid' => S11_XREF, 'discount_code' => 'varchar(32)|NO|ascii_bin', 'line_count' => S11_INT,
        'discount_centavos' => S11_MONEY, 'vat_exempt_centavos' => S11_MONEY,
    ])->and(spec11Indexes('rpt_sales_discount_daily'))->toBe(['unique PRIMARY(date,terminal_ulid,discount_code)'])
        ->and(spec11Columns('rpt_sales_payment_daily'))->toBe([
            'date' => 'date|NO|', 'terminal_ulid' => S11_XREF, 'method' => 'varchar(32)|NO|ascii_bin', 'payment_count' => S11_INT, 'amount_centavos' => S11_MONEY,
        ])->and(spec11Indexes('rpt_sales_payment_daily'))->toBe(['unique PRIMARY(date,terminal_ulid,method)']);
});

it('creates rpt_payroll_entries as in 01b §6.7 with the hours of ADR 035 item 9', function (): void {
    $money = array_fill_keys(array_map(fn ($m) => $m.'_centavos', ['gross', 'sss', 'philhealth', 'pagibig', 'taxable', 'tax', 'loans', 'other_deductions', 'total_deductions', 'net']), S11_MONEY);
    expect(spec11Columns('rpt_payroll_entries'))->toBe([
        'entry_ulid' => S11_XREF, 'run_ulid' => S11_XREF, 'period_code' => 'varchar(16)|NO|ascii_bin',
        'pay_date' => 'date|NO|', 'employee_ulid' => S11_XREF, 'employee_no' => 'varchar(20)|NO|ascii_bin',
        'employee_name' => 'varchar(200)|NO|utf8mb4_0900_ai_ci', 'department_name' => S11_NAME100, 'position_title' => S11_NAME100,
        'basic_hours_x100' => S11_INT, 'honorarium_hours_x100' => S11_INT, 'other_hours_x100' => S11_INT,
        ...$money,
    ])->and(spec11Indexes('rpt_payroll_entries'))->toBe([
        'idx_rpt_payroll_entries_employee_ulid_pay_date(employee_ulid,pay_date)',
        'idx_rpt_payroll_entries_pay_date(pay_date)',
        'idx_rpt_payroll_entries_run_ulid(run_ulid)',
        'unique PRIMARY(entry_ulid)',
    ]);
});

it('creates rpt_headcount_daily as in 01b §6.7', function (): void {
    expect(spec11Columns('rpt_headcount_daily'))->toBe([
        'date' => 'date|NO|', 'department_ulid' => S11_XREF, 'status' => 'varchar(16)|NO|ascii_bin',
        'headcount' => S11_INT, 'hires' => S11_INT, 'separations' => S11_INT,
    ])->and(spec11Indexes('rpt_headcount_daily'))->toBe(['unique PRIMARY(date,department_ulid,status)']);
});

it('creates rpt_exports as in 01b §6.7', function (): void {
    expect(spec11Columns('rpt_exports'))->toBe([
        'id' => 'bigint unsigned|NO|', 'ulid' => 'char(26)|NO|ascii_bin', 'user_ulid' => S11_XREF,
        'report' => 'varchar(64)|NO|ascii_bin', 'params' => 'json|NO|', 'format' => 'varchar(32)|NO|ascii_bin',
        'reason' => 'varchar(255)|NO|utf8mb4_0900_ai_ci', 'status' => 'varchar(32)|NO|ascii_bin', 'row_count' => 'int unsigned|YES|',
        'file_key' => 'varchar(255)|YES|utf8mb4_0900_ai_ci', 'error' => 'varchar(255)|YES|utf8mb4_0900_ai_ci',
        'expires_at' => 'datetime(6)|YES|', 'created_at' => 'datetime(6)|NO|', 'updated_at' => 'datetime(6)|NO|',
    ])->and(spec11Indexes('rpt_exports'))->toBe([
        'idx_rpt_exports_status_expires_at(status,expires_at)',
        'idx_rpt_exports_user_ulid_created_at(user_ulid,created_at)',
        'unique PRIMARY(id)',
        'unique uq_rpt_exports_ulid(ulid)',
    ]);
});

it('creates the access review tables as in 01b §6.7', function (): void {
    expect(spec11Columns('rpt_access_reviews'))->toBe([
        'id' => 'bigint unsigned|NO|', 'ulid' => 'char(26)|NO|ascii_bin', 'started_by' => S11_XREF, 'started_at' => 'datetime(6)|NO|',
        'signed_off_by' => S11_XREF_NULL, 'signed_off_at' => 'datetime(6)|YES|', 'status' => 'varchar(32)|NO|ascii_bin', 'version' => S11_INT,
    ])->and(spec11Columns('rpt_access_review_items'))->toBe([
        'id' => 'bigint unsigned|NO|', 'review_id' => 'bigint unsigned|NO|', 'user_ulid' => S11_XREF, 'snapshot' => 'json|NO|',
        'decision' => 'varchar(32)|NO|ascii_bin', 'comment' => 'varchar(500)|YES|utf8mb4_0900_ai_ci',
        'decided_by' => S11_XREF_NULL, 'decided_at' => 'datetime(6)|YES|',
    ])->and(spec11Indexes('rpt_access_review_items'))->toBe([
        'unique PRIMARY(id)',
        'unique uq_rpt_access_review_items_review_id_user_ulid(review_id,user_ulid)',
    ]);
});

it('enforces the enum checks', function (string $table, array $row): void {
    expect(fn () => DB::table($table)->insert($row))->toThrow(QueryException::class);
})->with([
    'export format' => ['rpt_exports', ['ulid' => str_pad('EX', 26, '0'), 'user_ulid' => str_pad('U', 26, '0'), 'report' => 'x', 'params' => '{}', 'format' => 'xlsx', 'reason' => 'Audit', 'status' => 'queued', 'created_at' => '2026-12-01', 'updated_at' => '2026-12-01']],
    'review status' => ['rpt_access_reviews', ['ulid' => str_pad('AR', 26, '0'), 'started_by' => str_pad('U', 26, '0'), 'started_at' => '2026-12-01', 'status' => 'closed']],
    'payroll hours' => ['rpt_payroll_entries', ['entry_ulid' => str_pad('E', 26, '0'), 'run_ulid' => str_pad('R', 26, '0'), 'period_code' => '2026-11-A', 'pay_date' => '2026-11-13', 'employee_ulid' => str_pad('M', 26, '0'), 'employee_no' => 'EMP-1', 'employee_name' => 'A', 'department_name' => 'B', 'position_title' => 'C', 'basic_hours_x100' => 100000]],
]);
