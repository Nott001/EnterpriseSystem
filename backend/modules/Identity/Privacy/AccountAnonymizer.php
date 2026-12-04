<?php

declare(strict_types=1);

namespace Modules\Identity\Privacy;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Application\Account\AvatarStorage;
use Modules\Identity\Application\Account\MyProfile;
use Modules\Shared\Application\Privacy\AnonymizationPlan;
use Modules\Shared\Application\Privacy\AnonymizationPlanEntry;
use Modules\Shared\Application\Privacy\AnonymizationResult;
use Modules\Shared\Application\Privacy\AnonymizedName;
use Modules\Shared\Application\Privacy\Anonymizer;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Domain\Clock;

/** Identity's erasure plan: disable and revoke while the account is retained, then anonymize it. */
final readonly class AccountAnonymizer implements Anonymizer
{
    public function __construct(private Clock $clock, private AvatarStorage $avatars) {}

    public function module(): string
    {
        return 'identity';
    }

    public function plan(SubjectRef $subject, HeldSubjects $held, RetentionRules $rules): AnonymizationPlan
    {
        if ($this->isHeld($subject, $held)) {
            return new AnonymizationPlan([new AnonymizationPlanEntry('identity.accounts', AnonymizationPlanEntry::HELD, 'Active legal hold')]);
        }

        $user = $this->user($subject);
        if ($user === null) {
            return new AnonymizationPlan([]);
        }

        $rule = $rules->active('identity.accounts') ?? throw new \RuntimeException('Missing identity.accounts retention rule.');
        $until = $this->retentionEnd($user['employee_ulid'], $rule->retainDays);
        if ($until !== null && $this->clock->now() < $until) {
            return new AnonymizationPlan([
                new AnonymizationPlanEntry('identity.accounts', AnonymizationPlanEntry::BLOCK, $rule->basisNote, $until),
            ]);
        }

        return new AnonymizationPlan([
            new AnonymizationPlanEntry('identity.accounts', AnonymizationPlanEntry::ERASE, $rule->basisNote),
        ]);
    }

    public function apply(SubjectRef $subject, AnonymizationPlan $plan): AnonymizationResult
    {
        if ($plan->held()) {
            return AnonymizationResult::empty();
        }

        $user = $this->user($subject);
        if ($user === null) {
            return AnonymizationResult::empty();
        }

        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        foreach ($plan->entries as $entry) {
            if ($entry->category !== 'identity.accounts') {
                continue;
            }
            if ($entry->outcome === AnonymizationPlanEntry::BLOCK) {
                if ($user['status'] === 'disabled') {
                    return new AnonymizationResult(['identity.accounts' => 0]);
                }
                DB::table('iam_users')->where('id', $user['id'])->update([
                    'status' => 'disabled',
                    'updated_at' => $now,
                ]);
                $this->revoke($user['id']);

                return new AnonymizationResult(['identity.accounts' => 1]);
            }
            if ($entry->outcome !== AnonymizationPlanEntry::ERASE || str_starts_with((string) $user['username'], 'anon-')) {
                return new AnonymizationResult(['identity.accounts' => 0]);
            }

            $name = AnonymizedName::for((string) ($user['employee_ulid'] ?? $user['ulid']));
            if (is_string($user['avatar_key'] ?? null)) {
                $this->avatars->delete($user['avatar_key'], MyProfile::SIZES);
            }
            DB::table('iam_users')->where('id', $user['id'])->update([
                'username' => 'anon-'.substr($name, 11),
                'display_name' => $name,
                'avatar_key' => null,
                'email_enc' => null,
                'email_bidx' => null,
                'password_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                'status' => 'disabled',
                'must_change_password' => false,
                'failed_attempts' => 0,
                'locked_until' => null,
                'updated_at' => $now,
            ]);
            $this->revoke($user['id']);

            return new AnonymizationResult(['identity.accounts' => 1]);
        }

        return new AnonymizationResult(['identity.accounts' => 0]);
    }

    /** @return array<string, mixed>|null */
    private function user(SubjectRef $subject): ?array
    {
        $row = null;
        if ($subject->userUlid !== null) {
            $row = DB::table('iam_users')->where('ulid', $subject->userUlid)->first();
        } elseif ($subject->employeeUlid !== null) {
            $row = DB::table('iam_users')->where('employee_ulid', $subject->employeeUlid)->first();
        }

        return $row === null ? null : (array) $row;
    }

    private function isHeld(SubjectRef $subject, HeldSubjects $held): bool
    {
        return ($subject->employeeUlid !== null && $held->has('employee', $subject->employeeUlid))
            || ($subject->userUlid !== null && $held->has('user', $subject->userUlid));
    }

    private function revoke(int $userId): void
    {
        DB::table('sessions')->where('user_id', $userId)->delete();
        DB::table('iam_mfa')->where('user_id', $userId)->delete();
        DB::table('iam_recovery_codes')->where('user_id', $userId)->delete();
        DB::table('iam_password_resets')->where('user_id', $userId)->delete();
    }

    private function retentionEnd(?string $employeeUlid, int $days): ?DateTimeImmutable
    {
        if ($employeeUlid === null) {
            return null;
        }
        $separated = DB::table('hr_employees')->where('ulid', $employeeUlid)->value('date_separated');
        if ($separated === null) {
            return null;
        }

        return (new DateTimeImmutable(substr((string) $separated, 0, 10).' 00:00:00', new \DateTimeZone('UTC')))->modify("+{$days} days");
    }
}
