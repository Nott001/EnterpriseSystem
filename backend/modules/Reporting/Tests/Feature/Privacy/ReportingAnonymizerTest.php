<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Reporting\Privacy\ReportingAnonymizer;
use Modules\Shared\Application\Privacy\AnonymizationPlanEntry;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T00:00:00Z')));
    $this->employee = EmployeeFixtures::employee();
    $this->anonymizer = app(ReportingAnonymizer::class);
    $this->rules = app(RetentionRules::class);
});

function insertReportedPayrollEntry(object $employee, string $payDate): void
{
    DB::table('rpt_payroll_entries')->insert([
        'entry_ulid' => (string) Str::ulid(), 'run_ulid' => (string) Str::ulid(),
        'period_code' => 'P1', 'pay_date' => $payDate, 'employee_ulid' => $employee->ulid,
        'employee_no' => $employee->employee_no, 'employee_name' => 'Maria Dela Cruz',
        'department_name' => 'Operations', 'position_title' => 'Clerk',
        'basic_hours_x100' => 8800, 'honorarium_hours_x100' => 0, 'other_hours_x100' => 0,
        'gross_centavos' => 1000, 'sss_centavos' => 20, 'philhealth_centavos' => 20, 'pagibig_centavos' => 20,
        'taxable_centavos' => 940, 'tax_centavos' => 40, 'loans_centavos' => 0, 'other_deductions_centavos' => 0,
        'total_deductions_centavos' => 100, 'net_centavos' => 900,
    ]);
}

it('follows payroll: blocks names while retained and replaces them after retention', function (): void {
    insertReportedPayrollEntry($this->employee, '2026-01-15');
    $subject = new SubjectRef(employeeUlid: $this->employee->ulid);
    $plan = $this->anonymizer->plan($subject, HeldSubjects::none(), $this->rules);
    expect($plan->entries[0]->outcome)->toBe(AnonymizationPlanEntry::BLOCK);

    DB::table('rpt_payroll_entries')->update(['pay_date' => '2010-01-15']);
    $plan = $this->anonymizer->plan($subject, HeldSubjects::none(), $this->rules);
    expect($plan->entries[0]->outcome)->toBe(AnonymizationPlanEntry::ERASE);

    expect($this->anonymizer->apply($subject, $plan)->total())->toBe(1);
    expect(DB::table('rpt_payroll_entries')->value('employee_name'))->toStartWith('ANONYMIZED-')
        ->and(DB::table('rpt_payroll_entries')->value('net_centavos'))->toBe(900);
});

it('replaces access review item names for the account', function (): void {
    $user = app(UserRepository::class)->create(
        username: 'cashier.one', displayName: 'Cashier One', email: null,
        passwordHash: Hash::make('correct horse battery staple'),
    );
    $reviewId = DB::table('rpt_access_reviews')->insertGetId([
        'ulid' => (string) Str::ulid(), 'started_by' => '01KB0USR000000000000000001',
        'started_at' => '2026-11-01 00:00:00.000000', 'status' => 'in_progress', 'version' => 1,
    ]);
    DB::table('rpt_access_review_items')->insert([
        'review_id' => $reviewId, 'user_ulid' => $user->ulid,
        'snapshot' => json_encode(['username' => 'cashier.one', 'display_name' => 'Cashier One', 'roles' => ['CASHIER']]),
        'decision' => 'pending',
    ]);
    $subject = new SubjectRef(userUlid: $user->ulid);

    $plan = $this->anonymizer->plan($subject, HeldSubjects::none(), $this->rules);
    expect($this->anonymizer->apply($subject, $plan)->total())->toBe(1);

    /** @var array<string, mixed> $snapshot */
    $snapshot = json_decode((string) DB::table('rpt_access_review_items')->value('snapshot'), true, flags: JSON_THROW_ON_ERROR);
    expect($snapshot['display_name'])->toStartWith('ANONYMIZED-')
        ->and($snapshot['username'])->toMatch('/^anon-[0-9a-f]{8}$/')
        ->and($snapshot['roles'])->toBe(['CASHIER']);
});

it('returns held and changes nothing under a legal hold', function (): void {
    insertReportedPayrollEntry($this->employee, '2010-01-15');
    $subject = new SubjectRef(employeeUlid: $this->employee->ulid);
    $held = new HeldSubjects(['employee' => [$this->employee->ulid]]);
    $before = DB::table('rpt_payroll_entries')->first();

    $plan = $this->anonymizer->plan($subject, $held, $this->rules);

    expect($plan->held())->toBeTrue()
        ->and($this->anonymizer->apply($subject, $plan)->total())->toBe(0)
        ->and(DB::table('rpt_payroll_entries')->first())->toEqual($before);
});
