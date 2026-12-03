<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Contracts\Session\Session;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\ModuleServiceProvider;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * "View as" (ADR 040 item 6): an admin with users.view_as sees the app as a non-privileged user, read-only and
 * with personal data masked, for at most MINUTES. Start and end are audited under the admin's name.
 */
final readonly class ViewAs
{
    public const MINUTES = 30;

    public function __construct(
        private RoleRepository $roles,
        private AuditLogger $audit,
        private TransactionManager $tx,
        private Clock $clock,
    ) {}

    public function start(Session $session, UserRecord $admin, UserRecord $target): int
    {
        if ($session->has(SessionKeys::VIEW_AS)) {
            throw new DomainRuleViolation('VIEW_AS_ACTIVE', 'Return to your own account before you view as someone else.');
        }
        if ($target->id === $admin->id) {
            throw new DomainRuleViolation('VIEW_AS_SELF', "You can't view as yourself.");
        }
        if (! $target->isActive()) {
            throw new DomainRuleViolation('VIEW_AS_INACTIVE', 'This account is disabled, so there is nothing to view.');
        }
        $permissions = $this->roles->permissionsOf($target->id);
        $privileged = array_filter($this->roles->rolesOf($target->id), fn ($r) => $r->isPrivileged);
        if ($privileged !== [] || array_intersect($permissions, ['users.manage', 'users.view_as']) !== []) {
            throw new Forbidden('VIEW_AS_NOT_ALLOWED', "You can't view as a user with an administrative role.");
        }

        $until = $this->clock->now()->getTimestamp() + self::MINUTES * 60;
        $this->tx->run(fn () => $this->audit->record('user.view_as_started', new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $target->ulid)));
        // The admin's own terminal binding (if any) must not carry into the viewed session, nor back out of it.
        $session->forget(SessionKeys::TERMINAL_ULID);
        $session->put(SessionKeys::VIEW_AS, ['target_id' => $target->id, 'target_ulid' => $target->ulid, 'until' => $until]);

        return $until;
    }

    public function stop(Session $session): void
    {
        $state = $session->get(SessionKeys::VIEW_AS);
        if (! is_array($state)) {
            return;
        }
        $session->forget([SessionKeys::VIEW_AS, SessionKeys::TERMINAL_ULID]);
        $ulid = (string) ($state['target_ulid'] ?? '');
        if ($ulid !== '') {
            $this->tx->run(fn () => $this->audit->record('user.view_as_ended', new AuditSubject(ModuleServiceProvider::SUBJECT_USER, $ulid)));
        }
    }
}
