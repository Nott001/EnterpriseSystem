<?php

declare(strict_types=1);

namespace Modules\Payroll\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\DemoActor;
use Modules\Payroll\Application\Loans\Loans;
use Modules\Payroll\Application\Periods\Periods;
use Modules\Payroll\Application\Runs\EntryEditor;
use Modules\Payroll\Application\Runs\PayRuns;
use Modules\Payroll\Application\Runs\RunComputer;
use Modules\Payroll\Application\Runs\RunWorkflow;
use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\PeriodRecord;
use Modules\Payroll\Infrastructure\Persistence\RunRecord;
use RuntimeException;

/**
 * Pay runs for the staging demo (ADR 038, 039): loans and savings deposits for some staff, then the 2026 semi-monthly
 * runs, created, computed and submitted by the demo payroll officer and approved and released by the demo approver, so
 * the separation of duties holds. A second payroll officer enters overtime, honoraria, other deductions and
 * adjustments on some entries before submission. The last period stays submitted, waiting for approval. Run after
 * EmployeesDemoSeeder and IdentityDemoSeeder. Runs once: a period that already has a run is skipped.
 */
final class PayrollDemoSeeder extends Seeder
{
    /** @var list<string> Released in order. */
    public array $periods = ['2026-07-A', '2026-07-B', '2026-08-A', '2026-08-B', '2026-09-A', '2026-09-B', '2026-10-A', '2026-10-B', '2026-11-A', '2026-11-B'];

    /** Created, computed and submitted, then left for the approver. Null for none. */
    public ?string $pending = '2026-12-A';

    /** How many employees get a loan or savings deposit. */
    public int $loans = 12;

    private const LOAN_TYPES = [
        ['sss_loan', 2_000_000, 100_000], ['pagibig_loan', 3_000_000, 125_000], ['salary_loan', 1_000_000, 100_000],
        ['savings_deposit', 0, 50_000], ['other_loan', 500_000, 50_000], ['faculty_savings_loan', 1_500_000, 75_000],
    ];

    public function run(): void
    {
        if (! app()->environment(DemoActor::ENVIRONMENTS)) {
            throw new RuntimeException('Demo data runs only in local, staging and testing.');
        }

        $actor = app(DemoActor::class);
        $runs = app(PayRuns::class);
        $computer = app(RunComputer::class);
        $workflow = app(RunWorkflow::class);
        app(Periods::class)->generate(2026, 'SEMI_MONTHLY');

        try {
            $this->loans($actor);
            $all = $this->pending === null ? $this->periods : [...$this->periods, $this->pending];
            foreach ($all as $n => $code) {
                $period = PeriodRecord::query()->where('payroll_group', 'SEMI_MONTHLY')->where('code', $code)->firstOrFail();
                if (RunRecord::query()->where('period_id', $period->id)->exists()) {
                    continue;
                }
                $actor->actAs('demo.payroll');
                $run = $computer->compute($runs->create(['period_id' => $period->ulid]));
                $run = $this->edit($actor, $computer, $run, $n);
                $actor->actAs('demo.payroll');
                $run = $workflow->submit($run);
                if ($code === $this->pending) {
                    continue;
                }
                $actor->actAs('demo.approver');
                $workflow->release($workflow->approve($run));
            }
        } finally {
            $actor->clear();
        }
    }

    private function loans(DemoActor $actor): void
    {
        if (DB::table('pay_loans')->exists() || $this->loans < 1) {
            return;
        }
        $first = PeriodRecord::query()->where('payroll_group', 'SEMI_MONTHLY')->where('code', $this->periods[0] ?? $this->pending)->firstOrFail();
        $employees = DB::table('hr_employees')->where('status', 'active')->orderBy('id')->limit($this->loans)->pluck('ulid');
        $actor->actAs('demo.payroll');
        foreach ($employees as $i => $ulid) {
            [$type, $principal, $amortization] = self::LOAN_TYPES[$i % count(self::LOAN_TYPES)];
            app(Loans::class)->create(['employee_id' => (string) $ulid, 'type' => $type, 'principal_centavos' => $principal,
                'amortization_centavos' => $amortization, 'start_period_id' => $first->ulid]);
        }
    }

    /** Overtime, honoraria, deductions and adjustments on a few entries, entered by the second payroll officer. */
    private function edit(DemoActor $actor, RunComputer $computer, RunRecord $run, int $n): RunRecord
    {
        $entries = EntryRecord::query()->where('run_id', $run->id)->orderBy('id')->get();
        if ($entries->isEmpty()) {
            return $run;
        }
        $actor->actAs('demo.payroll2');
        $editor = app(EntryEditor::class);
        foreach ($entries->values() as $i => $entry) {
            $input = match (($i + $n) % 7) {
                0 => ['basic_hours_x100' => 8_800 + 800 * (1 + $i % 3)],
                1 => ['honorarium_rate_centavos' => 15_000, 'honorarium_hours_x100' => 400, 'rate_change_reason' => 'Weekend inventory lead'],
                2 => ['other_deductions' => [['code' => 'OTHER_1', 'amount_centavos' => 25_000, 'note' => 'Uniform']]],
                3 => ['adjustments' => [['label' => 'Night differential', 'amount_centavos' => 48_000, 'note' => 'Inventory count']]],
                4 => ['basic_hours_x100' => 8_000, 'adjustments' => [['label' => 'Meal allowance', 'amount_centavos' => 30_000]]],
                default => null,
            };
            if ($input !== null) {
                $editor->update(RunRecord::query()->findOrFail($run->id), $entry, $input);
            }
        }

        $actor->actAs('demo.payroll');

        return $computer->compute(RunRecord::query()->findOrFail($run->id));
    }
}
