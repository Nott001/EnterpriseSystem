<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Payroll\Contracts\Events\PayRunReleased;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Modules\Reporting\Infrastructure\Listeners\ProjectPayRun;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Modules\Shared\Domain\Ulid;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

// Spec 11 §2: rpt_payroll_entries from PayRunReleased, rpt_headcount_daily from employee changes (ADR 035 items 7 and 9).

it('projects each released entry once, with hours and the run\'s snapshots', function (): void {
    $this->signInAs(['PAYROLL_OFFICER']);
    $run = $this->submittedRun();
    $this->approveAndRelease($run['id'], $this->makeUser(['PAYROLL_APPROVER']));
    app(ProjectPayRun::class)->handle(new PayRunReleased(new Ulid(strtoupper((string) Str::ulid())), new DateTimeImmutable, $run['id'], '2026-11-A', 'SEMI_MONTHLY', '2026-11-13', 1, 0, 0));

    $rows = DB::table('rpt_payroll_entries')->get();
    $released = DB::table('pay_runs')->where('ulid', $run['id'])->first();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->run_ulid)->toBe($run['id'])
        ->and($rows[0]->period_code)->toBe('2026-11-A')
        ->and($rows[0]->employee_ulid)->toBe($this->payrollAna->ulid)
        ->and((int) $rows[0]->basic_hours_x100)->toBeGreaterThan(0)
        ->and((int) $rows[0]->net_centavos)->toBe((int) $released->net_centavos)
        ->and((int) $rows[0]->gross_centavos)->toBe((int) $released->gross_centavos);

    $before = DB::table('rpt_payroll_entries')->get()->map(fn ($r) => (array) $r)->all();
    $this->artisan('reporting:rebuild', ['projection' => 'payroll', '--from' => '2026-11-01', '--to' => '2026-11-30'])->assertSuccessful();
    expect(DB::table('rpt_payroll_entries')->get()->map(fn ($r) => (array) $r)->all())->toBe($before)
        ->and(DB::table('rpt_processed_events')->where('listener', 'payroll.released')->count())->toBe(1);
});

it('counts headcount, hires and separations for today by department and employment status', function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-11-19T17:00:00Z'))); // 20 Nov, 01:00 in Manila
    $old = EmployeeFixtures::employee(['date_hired' => '2025-01-06']);
    $new = EmployeeFixtures::employee(['first_name' => 'Jose', 'surname' => 'Reyes', 'sss' => null, 'tin' => null, 'date_hired' => '2026-11-20']);

    $today = fn () => DB::table('rpt_headcount_daily')->where('date', '2026-11-20')->get(['status', 'headcount', 'hires', 'separations'])->map(fn ($r) => (array) $r)->all();
    expect($today())->toBe([['status' => $old->employment_status, 'headcount' => 2, 'hires' => 1, 'separations' => 0]]);

    $this->signInAs(['HR']);
    $this->satisfyReauth();
    $this->postJson("/api/v1/employees/{$old->ulid}/archive", ['date_separated' => '2026-11-20', 'reason' => 'Resigned'])->assertOk();
    // Separated today: still employed today (as activeInPayrollGroup counts it), and counted as a separation.
    expect($today())->toBe([['status' => $old->employment_status, 'headcount' => 2, 'hires' => 1, 'separations' => 1]]);

    $this->artisan('reporting:headcount-snapshot')->assertSuccessful();
    expect($today())->toHaveCount(1);
});
