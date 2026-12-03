<?php

declare(strict_types=1);

namespace Modules\Sales\Privacy;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\AnonymizationPlan;
use Modules\Shared\Application\Privacy\AnonymizationPlanEntry;
use Modules\Shared\Application\Privacy\AnonymizationResult;
use Modules\Shared\Application\Privacy\Anonymizer;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Domain\Clock;

/** Sales' erasure plan: null statutory discount references once the 10-year sales retention ends. */
final readonly class SalesAnonymizer implements Anonymizer
{
    public function __construct(private Clock $clock) {}

    public function module(): string
    {
        return 'sales';
    }

    public function plan(SubjectRef $subject, HeldSubjects $held, RetentionRules $rules): AnonymizationPlan
    {
        $userUlid = $this->userUlid($subject);
        if (($subject->employeeUlid !== null && $held->has('employee', $subject->employeeUlid))
            || ($userUlid !== null && $held->has('user', $userUlid))) {
            return new AnonymizationPlan([new AnonymizationPlanEntry('sales.discount_references', AnonymizationPlanEntry::HELD, 'Active legal hold')]);
        }
        if ($userUlid === null) {
            return new AnonymizationPlan([]);
        }
        $rule = $rules->active('sales.discount_references') ?? throw new \RuntimeException('Missing sales.discount_references retention rule.');
        $completed = $this->latestCompletedAt($userUlid);
        if ($completed === null) {
            return new AnonymizationPlan([]);
        }
        $until = (new DateTimeImmutable($completed, new \DateTimeZone('UTC')))->modify("+{$rule->retainDays} days");
        if ($this->clock->now() < $until) {
            return new AnonymizationPlan([
                new AnonymizationPlanEntry('sales.discount_references', AnonymizationPlanEntry::BLOCK, $rule->basisNote, $until),
            ]);
        }

        return new AnonymizationPlan([
            new AnonymizationPlanEntry('sales.discount_references', AnonymizationPlanEntry::ERASE, $rule->basisNote),
        ]);
    }

    public function apply(SubjectRef $subject, AnonymizationPlan $plan): AnonymizationResult
    {
        if ($plan->held()) {
            return AnonymizationResult::empty();
        }
        $userUlid = $this->userUlid($subject);
        if ($userUlid === null) {
            return AnonymizationResult::empty();
        }
        $erase = false;
        foreach ($plan->entries as $entry) {
            if ($entry->category === 'sales.discount_references' && $entry->outcome === AnonymizationPlanEntry::ERASE) {
                $erase = true;
            }
        }
        if (! $erase) {
            return new AnonymizationResult(['sales.discount_references' => 0]);
        }

        $updated = DB::table('pos_sale_lines')
            ->whereIn('sale_id', DB::table('pos_sales')->where('cashier_user_ulid', $userUlid)->select('id'))
            ->whereNotNull('discount_reference_enc')
            ->update(['discount_reference_enc' => null]);

        return new AnonymizationResult(['sales.discount_references' => $updated]);
    }

    private function userUlid(SubjectRef $subject): ?string
    {
        if ($subject->userUlid !== null) {
            return $subject->userUlid;
        }
        if ($subject->employeeUlid === null) {
            return null;
        }

        return DB::table('iam_users')->where('employee_ulid', $subject->employeeUlid)->value('ulid');
    }

    private function latestCompletedAt(string $userUlid): ?string
    {
        $value = DB::table('pos_sales')->where('cashier_user_ulid', $userUlid)->max('completed_at');

        return $value === null ? null : (string) $value;
    }
}
