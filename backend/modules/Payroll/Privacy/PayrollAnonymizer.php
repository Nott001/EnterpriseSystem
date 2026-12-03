<?php

declare(strict_types=1);

namespace Modules\Payroll\Privacy;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\AnonymizationPlan;
use Modules\Shared\Application\Privacy\AnonymizationPlanEntry;
use Modules\Shared\Application\Privacy\AnonymizationResult;
use Modules\Shared\Application\Privacy\AnonymizedName;
use Modules\Shared\Application\Privacy\Anonymizer;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Domain\Clock;

/** Payroll's erasure plan: block while statutory retention runs, then replace name snapshots only. */
final readonly class PayrollAnonymizer implements Anonymizer
{
    public function __construct(private Clock $clock) {}

    public function module(): string
    {
        return 'payroll';
    }

    public function plan(SubjectRef $subject, HeldSubjects $held, RetentionRules $rules): AnonymizationPlan
    {
        if (($subject->employeeUlid !== null && $held->has('employee', $subject->employeeUlid))
            || ($subject->userUlid !== null && $held->has('user', $subject->userUlid))) {
            return new AnonymizationPlan([new AnonymizationPlanEntry('payroll.records', AnonymizationPlanEntry::HELD, 'Active legal hold')]);
        }
        if ($subject->employeeUlid === null) {
            return new AnonymizationPlan([]);
        }
        $rule = $rules->active('payroll.records') ?? throw new \RuntimeException('Missing payroll.records retention rule.');
        $payDate = $this->latestPayDate($subject->employeeUlid);
        if ($payDate === null) {
            return new AnonymizationPlan([]);
        }
        $until = $this->retentionEnd($payDate, $rule->retainDays);
        if ($this->clock->now() < $until) {
            return new AnonymizationPlan([
                new AnonymizationPlanEntry('payroll.records', AnonymizationPlanEntry::BLOCK, $rule->basisNote, $until),
            ]);
        }

        return new AnonymizationPlan([
            new AnonymizationPlanEntry('payroll.records', AnonymizationPlanEntry::ERASE, $rule->basisNote),
        ]);
    }

    public function apply(SubjectRef $subject, AnonymizationPlan $plan): AnonymizationResult
    {
        if ($plan->held() || $subject->employeeUlid === null) {
            return AnonymizationResult::empty();
        }
        $erase = false;
        foreach ($plan->entries as $entry) {
            if ($entry->category === 'payroll.records' && $entry->outcome === AnonymizationPlanEntry::ERASE) {
                $erase = true;
            }
        }
        if (! $erase) {
            return new AnonymizationResult(['payroll.records' => 0]);
        }

        $updated = DB::table('pay_entries')
            ->where('employee_ulid', $subject->employeeUlid)
            ->where('employee_name', 'not like', 'ANONYMIZED-%')
            ->update([
                'employee_name' => AnonymizedName::for($subject->employeeUlid),
                'updated_at' => $this->clock->now()->format('Y-m-d H:i:s.u'),
            ]);

        return new AnonymizationResult(['payroll.records' => $updated]);
    }

    private function latestPayDate(string $employeeUlid): ?string
    {
        $date = DB::table('pay_entries as e')
            ->join('pay_runs as r', 'r.id', '=', 'e.run_id')
            ->join('pay_periods as p', 'p.id', '=', 'r.period_id')
            ->where('e.employee_ulid', $employeeUlid)
            ->max('p.pay_date');

        return $date === null ? null : (string) $date;
    }

    private function retentionEnd(string $payDate, int $days): DateTimeImmutable
    {
        $date = new DateTimeImmutable(substr($payDate, 0, 10).' 00:00:00', new \DateTimeZone('UTC'));

        return $date->setDate((int) $date->format('Y'), 12, 31)->modify("+{$days} days");
    }
}
