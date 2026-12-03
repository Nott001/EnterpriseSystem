<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestDatabase;

pest()->group('control:PCI-01');

/** @return array<string, string> column => "COLUMN_TYPE|IS_NULLABLE" */
function spec09Columns(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT COLUMN_NAME AS c, COLUMN_TYPE AS t, IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
        [TestDatabase::name(), $table],
    ))->mapWithKeys(fn ($r) => [$r->c => $r->t.'|'.$r->n])->all();
}

const SPEC09_NOW = '2026-12-02 00:00:00';

/** @param array<string, mixed> $overrides */
function spec09Shift(array $overrides = []): int
{
    static $n = 0;
    $n++;

    return (int) DB::table('pos_shifts')->insertGetId(array_merge([
        'ulid' => str_pad('S'.$n, 26, '0'), 'terminal_ulid' => str_pad('T'.$n, 26, '0'), 'terminal_code' => 'T01',
        'cashier_user_ulid' => str_pad('C'.$n, 26, '0'), 'status' => 'open', 'opened_at' => SPEC09_NOW, 'opening_float_centavos' => 200000,
    ], $overrides));
}

/** @param array<string, mixed> $overrides */
function spec09Sale(int $shiftId, array $overrides = []): int
{
    static $n = 0;
    $n++;

    return (int) DB::table('pos_sales')->insertGetId(array_merge([
        'ulid' => str_pad('SA'.$n, 26, '0'), 'receipt_no' => 'T01-'.str_pad((string) $n, 8, '0', STR_PAD_LEFT),
        'terminal_ulid' => str_pad('T', 26, '0'), 'terminal_code' => 'T01', 'shift_id' => $shiftId,
        'cashier_user_ulid' => str_pad('C', 26, '0'), 'cashier_name' => 'Cashier', 'profile_ulid' => str_pad('P', 26, '0'),
        'profile_name' => 'Food', 'profile_version' => 1, 'tax_mode' => 'none', 'vat_ppm' => 0, 'total_qty' => 5,
        'gross_total_centavos' => 76900, 'discount_total_centavos' => 19150, 'amount_due_centavos' => 57750,
        'paid_total_centavos' => 100000, 'change_centavos' => 42250, 'status' => 'completed', 'completed_at' => SPEC09_NOW,
    ], $overrides));
}

function spec09Violates(callable $insert, string $constraint): void
{
    expect($insert)->toThrow(fn (QueryException $e) => expect($e->getMessage())->toContain($constraint));
}

it('creates pos_sales as in 01b §6.5', function (): void {
    expect(spec09Columns('pos_sales'))->toBe([
        'id' => 'bigint unsigned|NO', 'ulid' => 'char(26)|NO', 'receipt_no' => 'varchar(32)|NO', 'terminal_ulid' => 'char(26)|NO',
        'terminal_code' => 'varchar(16)|NO', 'shift_id' => 'bigint unsigned|NO', 'cashier_user_ulid' => 'char(26)|NO',
        'cashier_name' => 'varchar(100)|NO', 'profile_ulid' => 'char(26)|NO', 'profile_name' => 'varchar(100)|NO',
        'profile_version' => 'int unsigned|NO', 'tax_mode' => 'varchar(32)|NO', 'vat_ppm' => 'int unsigned|NO',
        'total_qty' => 'int unsigned|NO', 'gross_total_centavos' => 'bigint|NO', 'discount_total_centavos' => 'bigint|NO',
        'amount_due_centavos' => 'bigint|NO', 'vatable_sales_centavos' => 'bigint|NO', 'vat_amount_centavos' => 'bigint|NO',
        'vat_exempt_sales_centavos' => 'bigint|NO', 'paid_total_centavos' => 'bigint|NO', 'change_centavos' => 'bigint|NO',
        'status' => 'varchar(32)|NO', 'completed_at' => 'datetime(6)|NO', 'voided_at' => 'datetime(6)|YES',
        'void_reason' => 'varchar(255)|YES', 'void_authorized_by' => 'char(26)|YES',
    ]);
});

it('keeps pos_payments to the PCI-01 columns', function (): void {
    expect(array_keys(spec09Columns('pos_payments')))
        ->toBe(['id', 'sale_id', 'method', 'amount_centavos', 'provider', 'reference_no', 'card_brand', 'card_last4']);
});

it('allows one open shift per terminal and per cashier, and frees them on close', function (): void {
    $first = spec09Shift(['terminal_ulid' => str_pad('TX', 26, '0'), 'cashier_user_ulid' => str_pad('CX', 26, '0')]);

    spec09Violates(fn () => spec09Shift(['terminal_ulid' => str_pad('TX', 26, '0')]), 'uq_pos_shifts_open_terminal_key');
    spec09Violates(fn () => spec09Shift(['cashier_user_ulid' => str_pad('CX', 26, '0')]), 'uq_pos_shifts_open_cashier_key');

    DB::table('pos_shifts')->where('id', $first)->update([
        'status' => 'closed', 'closed_at' => SPEC09_NOW, 'expected_cash_centavos' => 200000, 'counted_cash_centavos' => 199000, 'variance_centavos' => -1000,
    ]);
    expect(spec09Shift(['terminal_ulid' => str_pad('TX', 26, '0'), 'cashier_user_ulid' => str_pad('CX', 26, '0')]))->toBeInt();
});

it('enforces the shift close arithmetic', function (): void {
    $shift = spec09Shift();

    spec09Violates(fn () => DB::table('pos_shifts')->where('id', $shift)->update([
        'status' => 'closed', 'closed_at' => SPEC09_NOW, 'expected_cash_centavos' => 200000, 'counted_cash_centavos' => 199000, 'variance_centavos' => 0,
    ]), 'chk_pos_shifts_closed');
});

it('enforces the sale totals, line arithmetic and refunded quantity', function (): void {
    $shift = spec09Shift();

    spec09Violates(fn () => spec09Sale($shift, ['amount_due_centavos' => 57751]), 'chk_pos_sales_amount_due');
    spec09Violates(fn () => spec09Sale($shift, ['change_centavos' => 42251]), 'chk_pos_sales_change');

    $sale = spec09Sale($shift);
    $line = fn (array $o) => DB::table('pos_sale_lines')->insert(array_merge([
        'sale_id' => $sale, 'line_no' => 1, 'product_ulid' => str_pad('P', 26, '0'), 'sku' => 'A', 'name' => 'A',
        'unit_price_centavos' => 19100, 'qty' => 3, 'line_gross_centavos' => 57300, 'discount_code' => 'SENIOR',
        'discount_kind' => 'percent_line', 'discount_rate_ppm' => 300000, 'discount_centavos' => 17190, 'line_net_centavos' => 40110,
    ], $o));

    spec09Violates(fn () => $line(['line_gross_centavos' => 57301, 'line_net_centavos' => 40111]), 'chk_pos_sale_lines_line_gross');
    spec09Violates(fn () => $line(['line_net_centavos' => 40000]), 'chk_pos_sale_lines_line_net');
    spec09Violates(fn () => $line(['qty' => 10000, 'line_gross_centavos' => 191000000, 'line_net_centavos' => 190982810]), 'chk_pos_sale_lines_qty');
    spec09Violates(fn () => $line(['refunded_qty' => 4]), 'chk_pos_sale_lines_refunded_qty');
    $line([]);
});

it('rejects anything but four digits in card_last4, and a zero payment', function (): void {
    $sale = spec09Sale(spec09Shift());
    $pay = fn (array $o) => DB::table('pos_payments')->insert(array_merge(['sale_id' => $sale, 'method' => 'CARD_EXTERNAL', 'amount_centavos' => 100], $o));

    spec09Violates(fn () => $pay(['card_last4' => '12a4']), 'chk_pos_payments_card_last4');
    spec09Violates(fn () => $pay(['amount_centavos' => 0]), 'chk_pos_payments_amount');
    $pay(['card_last4' => '4242']);
});

it('allows one Z-reading per shift but many X-readings', function (): void {
    $shift = spec09Shift();
    $reading = fn (string $type, string $ulid) => DB::table('pos_readings')->insert([
        'ulid' => str_pad($ulid, 26, '0'), 'shift_id' => $shift, 'type' => $type, 'data' => '{}', 'generated_by' => str_pad('C', 26, '0'), 'generated_at' => SPEC09_NOW,
    ]);
    $reading('X', 'R1');
    $reading('X', 'R2');
    $reading('Z', 'R3');

    spec09Violates(fn () => $reading('Z', 'R4'), 'uq_pos_readings_z_key');
});

it('counts only the listed denominations, with one ₱20 count for bills and coins (ADR 030 item 7)', function (): void {
    $shift = spec09Shift();
    DB::table('pos_cash_counts')->insert(['shift_id' => $shift, 'denomination_centavos' => 2000, 'count' => 3]);

    spec09Violates(fn () => DB::table('pos_cash_counts')->insert(['shift_id' => $shift, 'denomination_centavos' => 2000, 'count' => 1]), 'PRIMARY');
    spec09Violates(fn () => DB::table('pos_cash_counts')->insert(['shift_id' => $shift, 'denomination_centavos' => 10, 'count' => 1]), 'chk_pos_cash_counts_denomination');
});

it('denies app_rw UPDATE and DELETE on payments, the cash ledger and readings, and DELETE on sales', function (string $sql): void {
    expect(fn () => DB::statement($sql))->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1142));
})->with([
    'UPDATE pos_payments' => 'UPDATE pos_payments SET amount_centavos = 1 WHERE id = 0',
    'DELETE pos_payments' => 'DELETE FROM pos_payments WHERE id = 0',
    'UPDATE pos_cash_movements' => 'UPDATE pos_cash_movements SET amount_centavos = 1 WHERE id = 0',
    'UPDATE pos_readings' => "UPDATE pos_readings SET data = '{}' WHERE id = 0",
    'DELETE pos_sales' => 'DELETE FROM pos_sales WHERE id = 0',
    'DELETE pos_sale_lines' => 'DELETE FROM pos_sale_lines WHERE id = 0',
]);
