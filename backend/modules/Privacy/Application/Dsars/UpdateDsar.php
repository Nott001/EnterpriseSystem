<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Dsars;

use DateTimeImmutable;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Privacy\Domain\Dsar;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * PATCH /privacy/dsars/{id} and POST …/verify-identity (ADR 037 item 5): status moves, denial with a legal
 * basis, one due-date extension with a reason, and the working note (`outcome`). Each change adds an event.
 */
final readonly class UpdateDsar
{
    public function __construct(
        private TransactionManager $transactions,
        private DsarStore $store,
        private AuditLogger $audit,
        private Clock $clock,
    ) {}

    /** @param array{status?: string, legal_basis_note?: string, outcome?: string, due_at?: string, reason?: string} $input */
    public function handle(string $ulid, array $input, string $actor, ?callable $assertVersion = null): void
    {
        $this->transactions->run(function () use ($ulid, $input, $actor, $assertVersion): void {
            $row = $this->store->find($ulid, lock: true);
            if ($assertVersion !== null) {
                $assertVersion($row);
            }
            $now = $this->clock->now();
            $changes = [];
            $events = [];
            $status = $input['status'] ?? null;

            if ($status !== null && ($status !== $row->status || $status === 'verified')) {
                Dsar::assertTransition((string) $row->status, $status);
                $changes['status'] = $status;
                if ($status === 'denied') {
                    $basis = trim((string) ($input['legal_basis_note'] ?? ''));
                    if ($basis === '') {
                        throw new DomainRuleViolation('DSAR_DENIAL_NEEDS_BASIS', 'Give the legal basis for denying the request.');
                    }
                    $changes['legal_basis_note'] = $basis;
                    $changes['closed_at'] = DsarStore::ts($now);
                }
                if ($status === 'verified') {
                    $changes['verified_by'] = $actor;
                    $changes['verified_at'] = DsarStore::ts($now);
                }
                if ($status === 'completed') {
                    $changes['closed_at'] = DsarStore::ts($now);
                }
                $events[] = [$status, null];
                if ($status === 'in_progress' && $row->type === 'correction') {
                    $events[] = ['correction_opened', null];
                }
            } elseif (isset($input['legal_basis_note'])) {
                $changes['legal_basis_note'] = $input['legal_basis_note'];
            }

            if (isset($input['due_at'])) {
                if (! Dsar::isOpen((string) $row->status)) {
                    throw new Conflict('DSAR_CLOSED', 'This request is closed.');
                }
                if ($this->store->hasEvent((int) $row->id, 'due_extended')) {
                    throw new Conflict('DSAR_DUE_ALREADY_EXTENDED', 'The due date can be extended only once.');
                }
                $due = new DateTimeImmutable($input['due_at']);
                if ($due <= new DateTimeImmutable((string) $row->due_at.'Z')) {
                    throw new DomainRuleViolation('VALIDATION_FAILED', '1 field needs attention.', ['errors' => ['due_at' => ['Choose a date after the current due date.']]]);
                }
                $changes['due_at'] = DsarStore::ts($due);
                $events[] = ['due_extended', $input['reason'] ?? null];
            }

            if (array_key_exists('outcome', $input)) {
                $existing = $row->outcome === null ? null : json_decode((string) $row->outcome, true);
                $changes['outcome'] = is_array($existing)
                    ? json_encode(['note' => $input['outcome']] + $existing, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                    : $input['outcome'];
                $events[] = ['note_updated', null];
            }

            if ($changes === []) {
                return;
            }
            $this->store->update($row, $changes, $now);
            foreach ($events as [$action, $note]) {
                $this->store->event((int) $row->id, $actor, $action, $note, $now);
            }
            $this->audit->record(
                'privacy.dsar_updated',
                new AuditSubject('privacy.dsar', $ulid),
                ['status' => $row->status],
                ['status' => $changes['status'] ?? $row->status, 'events' => array_column($events, 0)],
                $input['reason'] ?? null,
            );
        });
    }
}
