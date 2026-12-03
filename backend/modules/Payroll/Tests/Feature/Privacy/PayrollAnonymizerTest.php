<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Payroll\Privacy\PayrollAnonymizer;
use Modules\Shared\Application\Privacy\AnonymizationPlanEntry;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T00:00:00Z')));
    $this->employee = EmployeeFixtures::employee();
    $this->subject = new SubjectRef(employeeUlid: $this->employee->ulid);
    $this->anonymizer = app(PayrollAnonymizer::class);
    $this->rules = app(RetentionRules::class);
});

function insertPayrollEntry(object $employee, string $payDate): void
{
    $now = now()->format('Y-m-d H:i:s.u');
    $ruleSetId = (int) DB::table('pay_rule_sets')->orderBy('id')->value('id');
    $periodId = DB::table('pay_periods')->insertGetId([
        'ulid' => (string) Str::ulid(), 'payroll_group' => 'SEMI_MONTHLY',
        'code' => 'P-'.uniqid(), 'start_date' => $payDate, 'end_date' => $payDate, 'pay_date' => $payDate, 'cutoff_index' => 1,
    ]);
    $runId = DB::table('pay_runs')->insertGetId([
        'ulid' => (string) Str::ulid(), 'period_id' => $periodId, 'payroll_group' => 'SEMI_MONTHLY',
        'rule_set_id' => $ruleSetId, 'status' => 'released', 'headcount' => 1, 'gross_centavos' => 1000,
        'deductions_centavos' => 100, 'net_centavos' => 900, 'created_by' => '01KB0USR000000000000000001',
        'version' => 1, 'created_at' => $now, 'updated_at' => $now,
    ]);
    DB::table('pay_entries')->insert([
        'ulid' => (string) Str::ulid(), 'run_id' => $runId, 'employee_ulid' => $employee->ulid,
        'employee_no' => $employee->employee_no, 'employee_name' => 'Maria Dela Cruz',
        'department_name' => 'Operations', 'position_title' => 'Clerk',
        'basic_rate_centavos' => 12500, 'basic_hours_x100' => 8800,
        'honorarium_rate_centavos' => 0, 'honorarium_hours_x100' => 0,
        'other_rate_centavos' => 0, 'other_hours_x100' => 0,
        'gross_centavos' => 1000, 'sss_centavos' => 20, 'philhealth_centavos' => 20, 'pagibig_centavos' => 20,
        'taxable_centavos' => 940, 'tax_centavos' => 40, 'loans_centavos' => 0, 'other_deductions_centavos' => 0,
        'total_deductions_centavos' => 100, 'net_centavos' => 900, 'status' => 'computed', 'warnings' => null,
        'edited_by' => json_encode([]), 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
    ]);
}

it('blocks pay names while the statutory retention runs', function (): void {
    insertPayrollEntry($this->employee, '2026-01-15');

    $plan = $this->anonymizer->plan($this->subject, HeldSubjects::none(), $this->rules);

    expect($plan->entries[0]->outcome)->toBe(AnonymizationPlanEntry::BLOCK)
        ->and($plan->entries[0]->retainUntil)->not->toBeNull()
        ->and($this->anonymizer->apply($this->subject, $plan)->total())->toBe(0)
        ->and(DB::table('pay_entries')->where('employee_ulid', $this->employee->ulid)->value('employee_name'))->toBe('Maria Dela Cruz');
});

it('replaces name snapshots after retention and keeps every amount', function (): void {
    insertPayrollEntry($this->employee, '2010-01-15');
    $before = DB::table('pay_entries')->where('employee_ulid', $this->employee->ulid)->first();

    $plan = $this->anonymizer->plan($this->subject, HeldSubjects::none(), $this->rules);
    expect($plan->entries[0]->outcome)->toBe(AnonymizationPlanEntry::ERASE);

    expect($this->anonymizer->apply($this->subject, $plan)->total())->toBe(1);
    $after = DB::table('pay_entries')->where('employee_ulid', $this->employee->ulid)->first();

    expect($after->employee_name)->toStartWith('ANONYMIZED-')
        ->and($after->gross_centavos)->toBe($before->gross_centavos)
        ->and($after->net_centavos)->toBe($before->net_centavos)
        ->and($after->sss_centavos)->toBe($before->sss_centavos);

    expect($this->anonymizer->apply($this->subject, $plan)->total())->toBe(0);
});

it('returns held and changes nothing under a legal hold', function (): void {
    insertPayrollEntry($this->employee, '2010-01-15');
    $before = DB::table('pay_entries')->where('employee_ulid', $this->employee->ulid)->first();
    $held = new HeldSubjects(['employee' => [$this->employee->ulid]]);

    $plan = $this->anonymizer->plan($this->subject, $held, $this->rules);

    expect($plan->held())->toBeTrue()
        ->and($this->anonymizer->apply($this->subject, $plan)->total())->toBe(0)
        ->and(DB::table('pay_entries')->where('employee_ulid', $this->employee->ulid)->first())->toEqual($before);
});
