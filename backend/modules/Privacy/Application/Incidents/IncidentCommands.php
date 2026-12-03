<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Incidents;

use DateTimeImmutable;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Privacy\Domain\Incident;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;
use Modules\Privacy\Infrastructure\Incidents\IncidentStore;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

/**
 * The incident register's writes (spec 12 §2.1 item 6, ADR 037 items 21 and 22): record, edit, timeline note
 * and close. The audit keeps codes, flags and times only; titles and free text stay in the register.
 */
final readonly class IncidentCommands
{
    public const TEXT_FIELDS = ['title', 'reported_by_note', 'systems_affected', 'data_affected', 'containment_actions', 'root_cause', 'corrective_actions', 'lessons_learned'];

    public const TIME_FIELDS = ['discovered_at', 'npc_notified_at', 'subjects_notified_at'];

    public function __construct(
        private TransactionManager $transactions,
        private IncidentStore $store,
        private AuditLogger $audit,
        private Clock $clock,
        private UlidGenerator $ulids,
    ) {}

    /** @param array<string, mixed> $input */
    public function record(array $input, string $actor): string
    {
        $ulid = $this->ulids->generate()->value;
        $now = $this->clock->now();
        $discovered = new DateTimeImmutable((string) $input['discovered_at']);
        $breach = (bool) ($input['is_personal_data_breach'] ?? false);
        $row = ['ulid' => $ulid, 'category' => $input['category'], 'severity' => $input['severity'], 'status' => 'open',
            'discovered_at' => DsarStore::ts($discovered), 'is_personal_data_breach' => $breach,
            'npc_deadline_at' => ($d = Incident::deadline($discovered, $breach)) === null ? null : DsarStore::ts($d),
            'est_subjects' => $input['est_subjects'] ?? null, 'created_by' => $actor, 'version' => 1,
            'created_at' => DsarStore::ts($now), 'updated_at' => DsarStore::ts($now)];
        foreach (self::TEXT_FIELDS as $field) {
            $row[$field] = $input[$field] ?? null;
        }
        $this->transactions->run(function () use ($row, $actor, $now, $ulid): void {
            $id = $this->store->insert($row);
            $this->store->event($id, $actor, 'recorded', 'Incident recorded.', $now);
            $this->audit->record('privacy.incident_recorded', new AuditSubject('privacy.incident', $ulid), [], self::auditable($row));
        });

        return $ulid;
    }

    /** @param array<string, mixed> $input */
    public function update(string $ulid, array $input, string $actor, callable $assertVersion): void
    {
        $this->transactions->run(function () use ($ulid, $input, $actor, $assertVersion): void {
            $row = $this->store->find($ulid, lock: true);
            $assertVersion($row);
            if ($row->status === 'closed') {
                throw new Conflict('INCIDENT_CLOSED', 'This incident is closed.');
            }
            $now = $this->clock->now();
            $changes = [];
            foreach ([...self::TEXT_FIELDS, 'category', 'severity', 'est_subjects'] as $field) {
                if (array_key_exists($field, $input)) {
                    $changes[$field] = $input[$field];
                }
            }
            foreach (self::TIME_FIELDS as $field) {
                if (array_key_exists($field, $input)) {
                    $changes[$field] = $input[$field] === null ? null : DsarStore::ts(new DateTimeImmutable((string) $input[$field]));
                }
            }
            if (isset($input['status'])) {
                $changes['status'] = $input['status'];
            }
            $breach = array_key_exists('is_personal_data_breach', $input) ? (bool) $input['is_personal_data_breach'] : (bool) $row->is_personal_data_breach;
            if ((bool) $row->is_personal_data_breach && ! $breach && trim((string) ($input['reason'] ?? '')) === '') {
                throw new DomainRuleViolation('VALIDATION_FAILED', '1 field needs attention.', ['errors' => ['reason' => ['Say why this is not a personal data breach.']]]);
            }
            $changes['is_personal_data_breach'] = $breach;
            $discovered = new DateTimeImmutable(($changes['discovered_at'] ?? $row->discovered_at).'Z');
            $changes['npc_deadline_at'] = ($d = Incident::deadline($discovered, $breach)) === null ? null : DsarStore::ts($d);

            $this->store->update($row, $changes, $now);
            $events = [];
            if ($breach !== (bool) $row->is_personal_data_breach) {
                $events[] = [$breach ? 'breach_marked' : 'breach_cleared', $breach ? 'Marked as a personal data breach.' : 'Breach flag cleared: '.$input['reason']];
            }
            if (isset($changes['status']) && $changes['status'] !== $row->status) {
                $events[] = ['status_'.$changes['status'], 'Status changed to '.$changes['status'].'.'];
            }
            foreach (['npc_notified_at' => 'npc_notified', 'subjects_notified_at' => 'subjects_notified'] as $field => $action) {
                if (! empty($changes[$field]) && $row->{$field} === null) {
                    $events[] = [$action, 'Notification recorded.'];
                }
            }
            $events[] = ['updated', 'Fields updated: '.implode(', ', array_keys(array_diff_key($changes, ['npc_deadline_at' => 1, 'is_personal_data_breach' => 1]))).'.'];
            foreach ($events as [$action, $note]) {
                $this->store->event((int) $row->id, $actor, $action, $note, $now);
            }
            $this->audit->record('privacy.incident_updated', new AuditSubject('privacy.incident', $ulid), self::auditable((array) $row), self::auditable($changes + (array) $row), $input['reason'] ?? null);
        });
    }

    public function note(string $ulid, string $note, string $actor): void
    {
        $this->transactions->run(function () use ($ulid, $note, $actor): void {
            $row = $this->store->find($ulid, lock: true);
            $this->store->event((int) $row->id, $actor, 'note', $note, $this->clock->now());
            $this->audit->record('privacy.incident_note_added', new AuditSubject('privacy.incident', $ulid), [], ['status' => $row->status]);
        });
    }

    /** @param array<string, mixed> $input */
    public function close(string $ulid, array $input, string $actor): void
    {
        $this->transactions->run(function () use ($ulid, $input, $actor): void {
            $row = $this->store->find($ulid, lock: true);
            if ($row->status === 'closed') {
                throw new Conflict('INCIDENT_CLOSED', 'This incident is closed.');
            }
            $merged = array_merge((array) $row, array_filter($input, fn ($v) => $v !== null && $v !== ''), ['is_personal_data_breach' => (bool) $row->is_personal_data_breach]);
            Incident::assertClosable($merged);
            $now = $this->clock->now();
            $changes = ['status' => 'closed', 'closed_at' => DsarStore::ts($now)];
            foreach (['root_cause', 'corrective_actions', 'lessons_learned'] as $field) {
                $changes[$field] = $merged[$field];
            }
            foreach (['npc_notified_at', 'subjects_notified_at'] as $field) {
                if (! empty($input[$field])) {
                    $changes[$field] = DsarStore::ts(new DateTimeImmutable((string) $input[$field]));
                }
            }
            $this->store->update($row, $changes, $now);
            if (! empty($input['subjects_not_notified_reason'])) {
                $this->store->event((int) $row->id, $actor, 'subjects_not_notified', (string) $input['subjects_not_notified_reason'], $now);
            }
            $this->store->event((int) $row->id, $actor, 'closed', 'Incident closed.', $now);
            $this->audit->record('privacy.incident_closed', new AuditSubject('privacy.incident', $ulid), ['status' => $row->status], ['status' => 'closed']);
        });
    }

    /**
     * Codes, flags and times only (ADR 037 item 27).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function auditable(array $row): array
    {
        return array_intersect_key($row, array_flip(['category', 'severity', 'status', 'is_personal_data_breach', 'est_subjects', 'discovered_at', 'npc_deadline_at', 'npc_notified_at', 'subjects_notified_at']));
    }
}
