<?php

declare(strict_types=1);

namespace Modules\Payroll\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Identity\Contracts\DemoActor;
use Modules\Payroll\Application\Periods\Periods;
use Modules\Payroll\Application\Runs\PayRuns;
use Modules\Payroll\Application\Runs\RunComputer;
use Modules\Payroll\Application\Runs\RunWorkflow;
use Modules\Payroll\Infrastructure\Persistence\PeriodRecord;
use Modules\Payroll\Infrastructure\Persistence\RunRecord;
use RuntimeException;

/**
 * Released pay runs for the staging demo (ADR 038): the 2026 semi-monthly periods, then runs created, computed and
 * submitted by the demo payroll officer and approved and released by the demo approver, so the separation of duties
 * holds. Each employee gets their default hours and rates. Run after EmployeesDemoSeeder and IdentityDemoSeeder.
 * Runs once: a period that already has a run is skipped.
 */
final class PayrollDemoSeeder extends Seeder
{
    /** @var list<string> */
    public array $periods = ['2026-10-A', '2026-10-B', '2026-11-A', '2026-11-B'];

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
            foreach ($this->periods as $code) {
                $period = PeriodRecord::query()->where('payroll_group', 'SEMI_MONTHLY')->where('code', $code)->firstOrFail();
                if (RunRecord::query()->where('period_id', $period->id)->exists()) {
                    continue;
                }
                $actor->actAs('demo.payroll');
                $run = $runs->create(['period_id' => $period->ulid]);
                $run = $computer->compute($run);
                $run = $workflow->submit($run);
                $actor->actAs('demo.approver');
                $run = $workflow->approve($run);
                $workflow->release($run);
            }
        } finally {
            $actor->clear();
        }
    }
}
