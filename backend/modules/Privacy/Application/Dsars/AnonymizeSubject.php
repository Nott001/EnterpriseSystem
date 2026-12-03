<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Dsars;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Privacy\Application\LegalHolds\HeldSubjectsQuery;
use Modules\Privacy\Application\Registry\PrivacyParticipants;
use Modules\Privacy\Domain\Dsar;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Privacy\AnonymizationPlan;
use Modules\Shared\Application\Privacy\AnonymizationPlanEntry;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;

/**
 * POST /privacy/dsars/{id}/anonymize (spec 12 §2.1–2.2, ADR 037 items 11 and 12). Every module plans first;
 * a legal hold anywhere makes the whole request `held` and nothing changes. Otherwise each module erases what
 * no rule keeps and blocks the rest. The outcome summary is stored on the request for the outcome letter.
 */
final readonly class AnonymizeSubject
{
    public function __construct(
        private TransactionManager $transactions,
        private DsarStore $store,
        private SubjectResolver $subjects,
        private EmployeeDirectory $employees,
        private PrivacyParticipants $participants,
        private HeldSubjectsQuery $holds,
        private RetentionRules $rules,
        private AuditLogger $audit,
        private Clock $clock,
    ) {}

    public function handle(string $ulid, string $actor): void
    {
        $this->transactions->run(function () use ($ulid, $actor): void {
            $dsar = $this->store->find($ulid, lock: true);
            if ($dsar->type !== 'erasure') {
                throw new Conflict('DSAR_NOT_ERASURE', 'Only an erasure request runs the anonymizer.');
            }
            if (! Dsar::isVerified((string) $dsar->status) || ! Dsar::isOpen((string) $dsar->status)) {
                throw new Conflict('DSAR_NOT_VERIFIED', 'Verify the requester\'s identity first. A closed request cannot run the anonymizer.');
            }
            $subject = $this->subjects->resolve($dsar->subject_employee_ulid, $dsar->subject_user_ulid);
            if ($subject->employeeUlid !== null && $this->employees->find($subject->employeeUlid)?->status === 'active') {
                throw new Conflict('DSAR_SUBJECT_EMPLOYED', 'The subject is a current employee. Their records are kept under the employment contract.');
            }

            $held = $this->holds->active();
            $heldBySubject = $held->has('employee', (string) $subject->employeeUlid) || $held->has('user', (string) $subject->userUlid) || $held->has('dsar', $ulid);
            /** @var array<string, AnonymizationPlan> $plans */
            $plans = [];
            foreach ($this->participants->anonymizers() as $anonymizer) {
                $plans[$anonymizer->module()] = $anonymizer->plan($subject, $held, $this->rules);
            }
            $anyHeld = $heldBySubject || array_filter($plans, fn (AnonymizationPlan $p) => $p->held()) !== [];

            $categories = [];
            $counts = [];
            foreach ($plans as $module => $plan) {
                foreach ($plan->entries as $entry) {
                    $categories[] = [
                        'module' => $module,
                        'category' => $entry->category,
                        'outcome' => $anyHeld ? AnonymizationPlanEntry::HELD : $entry->outcome,
                        'basis' => $anyHeld && $entry->outcome !== AnonymizationPlanEntry::HELD ? 'Active legal hold on the subject' : $entry->basis,
                        'retain_until' => $anyHeld ? null : $entry->retainUntil?->format('Y-m-d'),
                    ];
                }
            }
            if (! $anyHeld) {
                foreach ($this->participants->anonymizers() as $anonymizer) {
                    $counts += $anonymizer->apply($subject, $plans[$anonymizer->module()])->counts;
                }
            }

            $now = $this->clock->now();
            $existing = $dsar->outcome === null ? [] : (json_decode((string) $dsar->outcome, true) ?: ['note' => $dsar->outcome]);
            $changes = ['outcome' => json_encode(['categories' => $categories, 'held' => $anyHeld] + (is_array($existing) ? $existing : []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
            if ($dsar->status === 'verified') {
                $changes['status'] = 'in_progress';
            }
            $this->store->update($dsar, $changes, $now);
            $this->store->event((int) $dsar->id, $actor, $anyHeld ? 'held' : 'anonymized', null, $now);
            $this->audit->record('privacy.dsar_anonymized', new AuditSubject('privacy.dsar', $ulid), ['status' => $dsar->status], [
                'held' => $anyHeld,
                'outcomes' => array_column($categories, 'outcome', 'category'),
                'counts' => $counts,
            ]);
        });
    }
}
