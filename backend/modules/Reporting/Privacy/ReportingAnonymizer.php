<?php

declare(strict_types=1);

namespace Modules\Reporting\Privacy;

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

/** Reporting projections follow payroll and identity: block names while retained, then replace snapshots. */
final readonly class ReportingAnonymizer implements Anonymizer
{
    private const ACCESS_BASIS = 'Access review snapshots follow the identity account.';

    public function __construct(private Clock $clock) {}

    public function module(): string
    {
        return 'reporting';
    }

    public function plan(SubjectRef $subject, HeldSubjects $held, RetentionRules $rules): AnonymizationPlan
    {
        if (($subject->employeeUlid !== null && $held->has('employee', $subject->employeeUlid))
            || ($subject->userUlid !== null && $held->has('user', $subject->userUlid))) {
            return new AnonymizationPlan([new AnonymizationPlanEntry('reporting.payroll_entries', AnonymizationPlanEntry::HELD, 'Active legal hold')]);
        }

        $entries = [];
        $userUlid = $this->userUlid($subject);

        if ($subject->employeeUlid !== null) {
            $payDate = $this->latestPayDate($subject->employeeUlid);
            if ($payDate !== null) {
                $rule = $rules->active('reporting.payroll_entries') ?? throw new \RuntimeException('Missing reporting.payroll_entries retention rule.');
                $until = $this->retentionEnd($payDate, $rule->retainDays);
                $entries[] = $this->clock->now() < $until
                    ? new AnonymizationPlanEntry('reporting.payroll_entries', AnonymizationPlanEntry::BLOCK, $rule->basisNote, $until)
                    : new AnonymizationPlanEntry('reporting.payroll_entries', AnonymizationPlanEntry::ERASE, $rule->basisNote);
            }
        }

        if ($userUlid !== null && DB::table('rpt_access_review_items')->where('user_ulid', $userUlid)->exists()) {
            $entries[] = new AnonymizationPlanEntry('reporting.access_reviews', AnonymizationPlanEntry::ERASE, self::ACCESS_BASIS);
        }

        return new AnonymizationPlan($entries);
    }

    public function apply(SubjectRef $subject, AnonymizationPlan $plan): AnonymizationResult
    {
        if ($plan->held()) {
            return AnonymizationResult::empty();
        }

        $counts = [];
        foreach ($plan->entries as $entry) {
            if ($entry->outcome !== AnonymizationPlanEntry::ERASE) {
                continue;
            }
            if ($entry->category === 'reporting.payroll_entries' && $subject->employeeUlid !== null) {
                $counts['reporting.payroll_entries'] = DB::table('rpt_payroll_entries')
                    ->where('employee_ulid', $subject->employeeUlid)
                    ->where('employee_name', 'not like', 'ANONYMIZED-%')
                    ->update(['employee_name' => AnonymizedName::for($subject->employeeUlid)]);
            }
            if ($entry->category === 'reporting.access_reviews') {
                $userUlid = $this->userUlid($subject);
                $counts['reporting.access_reviews'] = $userUlid === null ? 0 : $this->scrubAccessReviews($userUlid);
            }
        }

        return new AnonymizationResult($counts);
    }

    private function scrubAccessReviews(string $userUlid): int
    {
        $name = AnonymizedName::for($userUlid);
        $changed = 0;
        foreach (DB::table('rpt_access_review_items')->where('user_ulid', $userUlid)->get(['id', 'snapshot']) as $row) {
            /** @var array<string, mixed> $snapshot */
            $snapshot = json_decode((string) $row->snapshot, true, flags: JSON_THROW_ON_ERROR);
            $before = $snapshot;
            if (array_key_exists('display_name', $snapshot)) {
                $snapshot['display_name'] = $name;
            }
            if (array_key_exists('username', $snapshot)) {
                $snapshot['username'] = 'anon-'.substr($name, 11);
            }
            if ($snapshot === $before) {
                continue;
            }
            DB::table('rpt_access_review_items')->where('id', $row->id)->update([
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $changed++;
        }

        return $changed;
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

    private function latestPayDate(string $employeeUlid): ?string
    {
        $value = DB::table('rpt_payroll_entries')->where('employee_ulid', $employeeUlid)->max('pay_date');

        return $value === null ? null : (string) $value;
    }

    private function retentionEnd(string $payDate, int $days): DateTimeImmutable
    {
        $date = new DateTimeImmutable(substr($payDate, 0, 10).' 00:00:00', new \DateTimeZone('UTC'));

        return $date->setDate((int) $date->format('Y'), 12, 31)->modify("+{$days} days");
    }
}
