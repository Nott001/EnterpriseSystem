<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Dsars;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Privacy\Domain\WorkingDays;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

/** POST /privacy/dsars (spec 12 §2.1, ADR 037 items 4, 5 and 7). */
final readonly class CreateDsar
{
    public function __construct(
        private TransactionManager $transactions,
        private DsarStore $store,
        private SubjectResolver $subjects,
        private SettingsReader $settings,
        private AuditLogger $audit,
        private Clock $clock,
        private UlidGenerator $ulids,
    ) {}

    public function handle(string $type, string $name, string $contact, ?string $employeeUlid, ?string $userUlid, string $actor): string
    {
        if (! $this->subjects->exists($employeeUlid, $userUlid)) {
            throw new DomainRuleViolation('VALIDATION_FAILED', '1 field needs attention.', ['errors' => [
                $employeeUlid !== null ? 'subject_employee_id' : 'subject_user_id' => ['Choose an existing employee or user account.'],
            ]]);
        }
        $subject = $this->subjects->resolve($employeeUlid, $userUlid);
        $now = $this->clock->now();
        $days = (int) $this->settings->get('privacy', 'dsar_due_working_days');
        $ulid = $this->ulids->generate()->value;

        $this->transactions->run(function () use ($type, $name, $contact, $subject, $now, $days, $ulid, $actor): void {
            $id = $this->store->insert([
                'ulid' => $ulid,
                'type' => $type,
                'requester_name' => $name,
                'requester_contact' => $contact,
                'subject_employee_ulid' => $subject->employeeUlid,
                'subject_user_ulid' => $subject->userUlid,
                'received_at' => DsarStore::ts($now),
                'due_at' => DsarStore::ts(WorkingDays::dueAt($now, $days, (string) config('reporting.timezone', 'Asia/Manila'))),
                'status' => 'received',
                'version' => 1,
                'created_at' => DsarStore::ts($now),
                'updated_at' => DsarStore::ts($now),
            ]);
            $this->store->event($id, $actor, 'received', null, $now);
            $this->audit->record('privacy.dsar_received', new AuditSubject('privacy.dsar', $ulid), [], ['type' => $type, 'status' => 'received']);
        });

        return $ulid;
    }
}
