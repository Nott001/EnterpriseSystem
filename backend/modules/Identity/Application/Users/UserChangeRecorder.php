<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Users;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\ModuleServiceProvider;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Writes the audit row for a change to a user account (LOG-03) in the caller's transaction, and raises the
 * matching domain event once that transaction commits.
 */
final readonly class UserChangeRecorder
{
    public function __construct(
        private AuditLogger $audit,
        private EventBus $events,
        private TransactionManager $transactions,
        private UlidGenerator $ulids,
        private Clock $clock,
    ) {}

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function audit(
        string $action,
        UserRecord $user,
        array $before = [],
        array $after = [],
        ?string $reason = null,
        AuditOutcome $outcome = AuditOutcome::Success,
    ): void {
        $this->audit->record($action, new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $user->ulid), $before, $after, $reason, $outcome);
    }

    /** @param callable(Ulid, \DateTimeImmutable): DomainEvent $make */
    public function raise(callable $make): void
    {
        $event = $make($this->ulids->generate(), $this->clock->now());
        $this->transactions->afterCommit(fn () => $this->events->publish($event));
    }

    /**
     * The audited view of an account. Email and display name are classified PI, so the audit trail only shows
     * that they changed. Never includes hashes or secrets.
     *
     * @param  list<string>  $roleCodes
     * @return array<string, mixed>
     */
    public static function snapshot(UserRecord $user, array $roleCodes): array
    {
        return [
            'username' => $user->username,
            'display_name' => $user->display_name,
            'email' => $user->email(),
            'status' => $user->status,
            'must_change_password' => $user->must_change_password,
            'roles' => $roleCodes,
            'employee_id' => $user->employee_ulid,
        ];
    }
}
