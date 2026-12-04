<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Account;

use Modules\Audit\Contracts\AuditTrailQuery;
use Modules\Identity\Http\UserPresenter;

/** GET /me/security-activity: the user's own security events from the audit trail (spec 05 §3). */
final readonly class SecurityActivity
{
    public const LIMIT = 20;

    /** The spec 05 plan's audit action list. */
    public const ACTIONS = [
        'auth.login', 'auth.mfa_verified', 'auth.locked', 'auth.logout', 'auth.reauth',
        'auth.device_trusted', 'auth.mfa_trusted_device',
        'password.changed', 'password.reset_requested', 'password.reset',
        'mfa.enrolled', 'mfa.disabled', 'mfa.recovery_codes_regenerated',
        'user.created', 'user.updated', 'user.roles_changed', 'user.disabled', 'user.enabled', 'user.unlocked',
        'user.mfa_reset', 'user.password_reset_forced', 'user.password_reset_one_time', 'user.sessions_revoked',
        'user.profile_updated', 'user.avatar_changed', 'user.avatar_removed',
        'session.revoked',
    ];

    public function __construct(private AuditTrailQuery $trail) {}

    /** @return list<array{action: string, outcome: string, occurred_at: string|null, ip: string|null}> */
    public function recent(string $userUlid): array
    {
        return array_map(fn ($e) => [
            'action' => $e->action,
            'outcome' => $e->outcome,
            'occurred_at' => UserPresenter::time($e->occurredAt),
            'ip' => $e->ip,
        ], $this->trail->recentForUser($userUlid, self::ACTIONS, self::LIMIT));
    }
}
