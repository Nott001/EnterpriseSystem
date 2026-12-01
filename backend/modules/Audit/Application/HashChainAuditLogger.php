<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Audit\Domain\ChangeSet;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Ulid;
use Modules\Shared\Domain\UlidGenerator;

/** Builds the audit row (context, redacted diff) and appends it to the hash chain. */
final class HashChainAuditLogger implements AuditLogger
{
    private const ACTION_PATTERN = '/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)*$/';

    private const SUBJECT_TYPE_PATTERN = '/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)*$/';

    private const MAX_CODE = 64;

    private const MAX_REASON = 500;

    public function __construct(
        private readonly AuditLogStore $store,
        private readonly AuditContextProvider $contextProvider,
        private readonly ClassificationRegistry $classifications,
        private readonly Clock $clock,
        private readonly UlidGenerator $ulids,
    ) {}

    public function record(
        string $action,
        ?AuditSubject $subject = null,
        array $before = [],
        array $after = [],
        ?string $reason = null,
        AuditOutcome $outcome = AuditOutcome::Success,
    ): string {
        $this->assertValid($action, $subject);

        $context = $this->contextProvider->context();
        $subjectType = $subject->type ?? '';
        $changes = ChangeSet::diff(
            $before,
            $after,
            fn (string $field): bool => $this->classifications->classify($subjectType, $field)->isRedactedInAudit(),
        );
        $ulid = $this->ulids->generate()->value;

        $this->store->append([
            'ulid' => $ulid,
            'occurred_at' => $this->clock->now(),
            'actor_user_ulid' => $context->actorUserUlid,
            'actor_role' => $context->actorRole,
            'action' => $action,
            'subject_type' => $subject?->type,
            'subject_ulid' => $subject?->ulid,
            'outcome' => $outcome->value,
            'ip' => $context->ip,
            'user_agent' => $context->userAgent,
            'terminal_ulid' => $context->terminalUlid,
            'trace_id' => $context->traceId,
            'reason' => $reason === null ? null : mb_substr(mb_scrub($reason, 'UTF-8'), 0, self::MAX_REASON),
            'changes' => $changes === null ? null : self::asStored($changes),
        ]);

        return $ulid;
    }

    private function assertValid(string $action, ?AuditSubject $subject): void
    {
        if (strlen($action) > self::MAX_CODE || preg_match(self::ACTION_PATTERN, $action) !== 1) {
            throw new \InvalidArgumentException('Audit action must be a lowercase dotted code of at most 64 characters, e.g. "employee.updated".');
        }

        if ($subject !== null) {
            if (strlen($subject->type) > self::MAX_CODE || preg_match(self::SUBJECT_TYPE_PATTERN, $subject->type) !== 1) {
                throw new \InvalidArgumentException('Audit subject type must be lowercase snake_case codes joined by dots, at most 64 characters.');
            }
            if ($subject->ulid !== null && ! Ulid::isValid($subject->ulid)) {
                throw new \InvalidArgumentException('Audit subject ULID is not a valid ULID.');
            }
        }
    }

    /**
     * The changes exactly as they will read back from the JSON column, so the hash computed now
     * matches the one audit:verify recomputes later.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function asStored(array $changes): array
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

        /** @var array<string, mixed> */
        return json_decode(json_encode($changes, $flags), true, 512, JSON_THROW_ON_ERROR);
    }
}
