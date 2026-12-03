<?php

declare(strict_types=1);

namespace Modules\Employees\Privacy;

use DateTimeImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Employees\Application\Photos\EmployeePhotoStorage;
use Modules\Shared\Application\Privacy\AnonymizationPlan;
use Modules\Shared\Application\Privacy\AnonymizationPlanEntry;
use Modules\Shared\Application\Privacy\AnonymizationResult;
use Modules\Shared\Application\Privacy\AnonymizedName;
use Modules\Shared\Application\Privacy\Anonymizer;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Domain\Clock;

/** Employees' erasure plan: block while master retention runs, then erase the record (ADR 037 item 26). */
final readonly class EmployeeAnonymizer implements Anonymizer
{
    public function __construct(
        private Clock $clock,
        private EmployeePhotoStorage $photos,
    ) {}

    public function module(): string
    {
        return 'employees';
    }

    public function plan(SubjectRef $subject, HeldSubjects $held, RetentionRules $rules): AnonymizationPlan
    {
        if ($this->isHeld($subject, $held)) {
            return new AnonymizationPlan([new AnonymizationPlanEntry('employees.master', AnonymizationPlanEntry::HELD, 'Active legal hold')]);
        }

        $employee = $this->employee($subject->employeeUlid);
        if ($employee === null) {
            return new AnonymizationPlan([]);
        }

        $rule = $rules->active('employees.master') ?? throw new \RuntimeException('Missing employees.master retention rule.');
        $until = $this->retentionEnd($employee['date_separated'], $rule->retainDays);
        if ($until !== null && $this->clock->now() < $until) {
            return new AnonymizationPlan([
                new AnonymizationPlanEntry('employees.master', AnonymizationPlanEntry::BLOCK, $rule->basisNote, $until),
            ]);
        }

        return new AnonymizationPlan([
            new AnonymizationPlanEntry('employees.master', AnonymizationPlanEntry::ERASE, $rule->basisNote),
        ]);
    }

    public function apply(SubjectRef $subject, AnonymizationPlan $plan): AnonymizationResult
    {
        if ($plan->held()) {
            return AnonymizationResult::empty();
        }

        $employee = $this->employee($subject->employeeUlid);
        if ($employee === null) {
            return AnonymizationResult::empty();
        }

        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        foreach ($plan->entries as $entry) {
            if ($entry->category !== 'employees.master') {
                continue;
            }
            if ($entry->outcome === AnonymizationPlanEntry::BLOCK) {
                if ($employee['blocked_at'] === null) {
                    DB::table('hr_employees')->where('id', $employee['id'])->update(['blocked_at' => $now, 'updated_at' => $now]);

                    return new AnonymizationResult(['employees.master' => 1]);
                }

                return new AnonymizationResult(['employees.master' => 0]);
            }
            if ($entry->outcome !== AnonymizationPlanEntry::ERASE || $employee['status'] === 'anonymized') {
                return new AnonymizationResult(['employees.master' => 0]);
            }

            if ($employee['photo_key'] !== null) {
                $this->photos->delete((string) $employee['photo_key']);
            }

            $name = AnonymizedName::for((string) $employee['ulid']);
            DB::table('hr_employees')->where('id', $employee['id'])->update([
                'first_name' => $name,
                'middle_name' => null,
                'surname' => $name,
                'suffix' => null,
                'birthdate_enc' => Crypt::encryptString(''),
                'contact_enc' => null,
                'city' => null,
                'province' => null,
                'zip_code' => null,
                'sss_enc' => null,
                'sss_bidx' => null,
                'tin_enc' => null,
                'tin_bidx' => null,
                'philhealth_enc' => null,
                'pagibig_enc' => null,
                'bank_account_enc' => null,
                'emergency_enc' => null,
                'education_enc' => null,
                'photo_key' => null,
                'photo_consent_at' => null,
                'status' => 'anonymized',
                'updated_at' => $now,
            ]);

            return new AnonymizationResult(['employees.master' => 1]);
        }

        return new AnonymizationResult(['employees.master' => 0]);
    }

    /** @return array<string, mixed>|null */
    private function employee(?string $ulid): ?array
    {
        if ($ulid === null) {
            return null;
        }
        $row = DB::table('hr_employees')->where('ulid', $ulid)->first();

        return $row === null ? null : (array) $row;
    }

    private function isHeld(SubjectRef $subject, HeldSubjects $held): bool
    {
        return ($subject->employeeUlid !== null && $held->has('employee', $subject->employeeUlid))
            || ($subject->userUlid !== null && $held->has('user', $subject->userUlid));
    }

    private function retentionEnd(?string $separated, int $days): ?DateTimeImmutable
    {
        if ($separated === null || $separated === '') {
            return null;
        }

        return (new DateTimeImmutable(substr($separated, 0, 10).' 00:00:00', new \DateTimeZone('UTC')))->modify("+{$days} days");
    }
}
