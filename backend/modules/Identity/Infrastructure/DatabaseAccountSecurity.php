<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure;

use Modules\Audit\Contracts\AuditTrailQuery;
use Modules\Identity\Application\Roles\MfaRequirement;
use Modules\Identity\Contracts\AccountSecurity;
use Modules\Identity\Contracts\AccountSecuritySummary;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\SessionRepository;
use Modules\Identity\Infrastructure\Persistence\UserRepository;

final readonly class DatabaseAccountSecurity implements AccountSecurity
{
    public function __construct(
        private UserRepository $users,
        private RoleRepository $roles,
        private MfaRepository $mfa,
        private MfaRequirement $mfaRequirement,
        private SessionRepository $sessions,
        private AuditTrailQuery $auditTrail,
    ) {}

    public function summary(string $userUlid): ?AccountSecuritySummary
    {
        $user = $this->users->findByUlid($userUlid);
        if ($user === null) {
            return null;
        }
        // The newest auth.login is the current sign-in; the one before it is the "last login" worth showing.
        $logins = array_values(array_filter(
            $this->auditTrail->recentForUser($userUlid, ['auth.login'], 2),
            fn ($e) => $e->outcome === 'success',
        ));
        $previous = $logins[1] ?? null;

        return new AccountSecuritySummary(
            mfaEnrolled: $this->mfa->isConfirmed($user->id),
            mfaRequired: $this->mfaRequirement->requiresMfa($this->roles->rolesOf($user->id)),
            previousLoginAt: $previous?->occurredAt,
            previousLoginIp: $previous?->ip,
            activeSessions: count($this->sessions->listForUser($user->id)),
        );
    }

    public function lockedMfaRoles(): array
    {
        return array_values(array_map(
            fn (object $r) => (string) $r->code,
            array_filter($this->roles->all(), fn (object $r) => (bool) $r->requires_mfa),
        ));
    }
}
