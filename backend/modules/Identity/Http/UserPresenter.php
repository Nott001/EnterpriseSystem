<?php

declare(strict_types=1);

namespace Modules\Identity\Http;

use Modules\Identity\Application\Roles\MfaRequirement;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;

/**
 * The `user` resource (spec 05 plan, Task 3 contract). Shared by /auth/me and /users so both show the same
 * fields. Never includes hashes, secrets or internal IDs (02 §3).
 */
final readonly class UserPresenter
{
    public function __construct(private RoleRepository $roles, private MfaRepository $mfa, private MfaRequirement $mfaRequirement) {}

    /** @return array<string, mixed> */
    public function present(UserRecord $user): array
    {
        $names = array_column($this->roles->all(), 'name', 'code');
        $roles = $this->roles->rolesOf($user->id);

        return [
            'id' => $user->ulid,
            'type' => 'user',
            'username' => $user->username,
            'display_name' => $user->display_name,
            'email' => $user->email(),
            // ADR 043: the picture is served by GET /me/avatar; updated_at busts the browser cache after a change.
            'has_avatar' => $user->avatar_key !== null,
            'status' => $user->status,
            'roles' => array_map(
                fn ($r) => ['code' => $r->code, 'name' => (string) ($names[$r->code] ?? $r->code)],
                $roles,
            ),
            'mfa_enrolled' => $this->mfa->isConfirmed($user->id),
            // AUTH-05: true when any of the user's roles requires MFA (the UI hides "Turn off" then).
            'mfa_required' => $this->mfaRequirement->requiresMfa($roles),
            'must_change_password' => $user->must_change_password,
            'locked_until' => self::time($user->locked_until),
            'last_login_at' => self::time($user->last_login_at),
            'employee_id' => $user->employee_ulid,
            'created_at' => self::time($user->created_at),
            'updated_at' => self::time($user->updated_at),
        ];
    }

    /** ISO 8601 in UTC with offset (02 §3), e.g. 2026-11-30T01:02:03Z. */
    public static function time(?\DateTimeInterface $at): ?string
    {
        return $at === null ? null : \DateTimeImmutable::createFromInterface($at)
            ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
