<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Payroll\Privacy\PayrollRecordRetentionHandler;
use Modules\Shared\Application\Privacy\HeldSubjects;

const PR_NOW = '2026-12-01 00:00:00';
const PR_ACTOR = '01JD5Z8Q3N4M6P7R8S9T0V1W2X';
const PR_EMPLOYEE = '01JD5Z8Q3N4M6P7R8S9T0V1W2Y';

function prPeriod(string $code, string $payDate): int
{
    return (int) DB::table('pay_periods')->insertGetId([
        'ulid' => str_pad('PE'.$code, 26, '0'), 'payroll_group' => 'SEMI_MONTHLY', 'code' => $code,
        'start_date' => $payDate, 'end_date' => $payDate, 'pay_date' => $payDate, 'cutoff_index' => 1,
    ]);
}

function prRun(int $periodId, string $suffix): int
{
    $rule = DB::table('pay_rule_sets')->where('code', 'PH_2025')->where('status', 'active')->value('id')
        ?? DB::table('pay_rule_sets')->value('id');

    return (int) DB::table('pay_runs')->insertGetId([
        'ulid' => str_pad('RU'.$suffix, 26, '0'), 'period_id' => $periodId, 'payroll_group' => 'SEMI_MONTHLY',
        'rule_set_id' => $rule, 'status' => 'released', 'created_by' => PR_ACTOR,
        'created_at' => PR_NOW, 'updated_at' => PR_NOW,
    ]);
}

function prEntry(int $runId, string $ulid, string $name): int
{
    return (int) DB::table('pay_entries')->insertGetId([
        'ulid' => $ulid, 'run_id' => $runId, 'employee_ulid' => PR_EMPLOYEE, 'employee_no' => 'EMP-2010-0001',
        'employee_name' => $name, 'department_name' => 'Sales', 'position_title' => 'Clerk',
        'status' => 'draft', 'edited_by' => '[]', 'created_at' => PR_NOW, 'updated_at' => PR_NOW,
    ]);
}

it('replaces names once the pay year plus ten years has passed, keeping amounts', function (): void {
    $old = prEntry(prRun(prPeriod('2010-A', '2010-06-15'), 'OLD'), str_pad('ENOLD', 26, '0'), 'Dela Cruz, Juan');
    $new = prEntry(prRun(prPeriod('2025-A', '2025-06-15'), 'NEW'), str_pad('ENNEW', 26, '0'), 'Dela Cruz, Juan');
    $handler = app(PayrollRecordRetentionHandler::class);
    $now = new DateTimeImmutable('2026-12-01T00:00:00Z');

    expect($handler->count(3650, HeldSubjects::none(), $now))->toBe(1)
        ->and($handler->dispose(3650, HeldSubjects::none(), $now, 500)->count)->toBe(1)
        ->and($handler->dispose(3650, HeldSubjects::none(), $now, 500)->count)->toBe(0);

    expect(DB::table('pay_entries')->where('id', $old)->value('employee_name'))->toStartWith('ANONYMIZED-')
        ->and(DB::table('pay_entries')->where('id', $old)->value('net_centavos'))->toBe(0)
        ->and(DB::table('pay_entries')->where('id', $new)->value('employee_name'))->toBe('Dela Cruz, Juan');
});

it('skips a held employee', function (): void {
    prEntry(prRun(prPeriod('2010-B', '2010-06-15'), 'HELD'), str_pad('ENHELD', 26, '0'), 'Dela Cruz, Juan');
    $held = new HeldSubjects(['employee' => [PR_EMPLOYEE]]);
    $handler = app(PayrollRecordRetentionHandler::class);

    expect($handler->dispose(3650, $held, new DateTimeImmutable('2026-12-01T00:00:00Z'), 500)->count)->toBe(0);
});
