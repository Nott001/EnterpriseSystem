<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Auth;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Session\Session;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\Contracts\UserIdentity;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\PermissionChecker;
use Modules\Shared\Domain\Clock;

/**
 * The signed-in user from the session guard. Also the real ActorResolver and PermissionChecker, so every
 * `permission:` route and every audit row sees the same user.
 *
 * Nobody is signed in while the sign-in waits for MFA. In the password-change and MFA-enrolment stages the
 * user is known; EnforceAuthStage limits which routes they may call.
 *
 * "View as" (ADR 040 item 6): while an admin views the app as another user, identity() and the permission checks
 * answer for that user, so every page shows their point of view. The audit actor (ActorResolver) stays the
 * admin, and EnforceViewAs keeps the session read-only and masks personal data.
 */
final class SessionCurrentUser implements ActorResolver, CurrentUser, PermissionChecker
{
    private ?string $memoKey = null;

    private ?UserIdentity $memo = null;

    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Container $container,
        private readonly RoleRepository $roles,
        private readonly Clock $clock,
    ) {}

    public function identity(): ?UserIdentity
    {
        $real = $this->realUser();
        if ($real === null) {
            return null;
        }
        $viewed = $this->viewedUser();

        return $this->identityOf($viewed ?? $real);
    }

    /** The signed-in user themself, even while they view the app as someone else. */
    public function realIdentity(): ?UserIdentity
    {
        $real = $this->realUser();

        return $real === null ? null : $this->identityOf($real, memo: false);
    }

    public function isViewingAs(): bool
    {
        return $this->viewAs() !== null;
    }

    /** @return array{user: UserRecord, until: int}|null the user being viewed, while "view as" is on and unexpired */
    public function viewAs(): ?array
    {
        $viewed = $this->realUser() === null ? null : $this->viewedUser();
        $state = $this->session()?->get(SessionKeys::VIEW_AS);

        return $viewed === null || ! is_array($state) ? null : ['user' => $viewed, 'until' => (int) ($state['until'] ?? 0)];
    }

    private function realUser(): ?UserRecord
    {
        $user = $this->auth->guard('web')->user();
        $stage = $this->stage();
        if (! $user instanceof UserRecord || ! $user->isActive() || $stage === null || $stage === SessionStage::PendingMfa) {
            return null;
        }

        return $user;
    }

    /** The viewed user, or null; an expired or no-longer-valid "view as" is ended here. */
    private function viewedUser(): ?UserRecord
    {
        $session = $this->session();
        $state = $session?->get(SessionKeys::VIEW_AS);
        if (! is_array($state)) {
            return null;
        }
        $target = UserRecord::query()->find((int) ($state['target_id'] ?? 0));
        if ($target === null || ! $target->isActive() || (int) ($state['until'] ?? 0) <= $this->clock->now()->getTimestamp()) {
            $session?->forget([SessionKeys::VIEW_AS, SessionKeys::TERMINAL_ULID]);

            return null;
        }

        return $target;
    }

    private function identityOf(UserRecord $user, bool $memo = true): UserIdentity
    {

        $terminal = $this->session()?->get(SessionKeys::TERMINAL_ULID);
        $terminal = is_string($terminal) ? $terminal : null;
        $key = $user->id.':'.$user->version.':'.$terminal;
        if (! $memo || $this->memoKey !== $key) {
            $identity = new UserIdentity(
                $user->ulid,
                $user->username,
                $user->display_name,
                array_map(fn ($r) => $r->code, $this->roles->rolesOf($user->id)),
                $this->roles->permissionsOf($user->id),
                $user->employee_ulid,
                $terminal,
            );
            if (! $memo) {
                return $identity;
            }
            $this->memo = $identity;
            $this->memoKey = $key;
        }

        /** @var UserIdentity */
        return $this->memo;
    }

    public function stage(): ?SessionStage
    {
        $session = $this->session();
        $value = $session?->get(SessionKeys::STAGE);

        return is_string($value) ? SessionStage::tryFrom($value) : null;
    }

    public function isFullySignedIn(): bool
    {
        return $this->stage() === SessionStage::Complete && $this->identity() !== null;
    }

    public function can(string $permission): bool
    {
        return $this->identity()?->can($permission) ?? false;
    }

    /** The audit actor: always the signed-in user, never the user they are viewing as. */
    public function currentUserUlid(): ?string
    {
        return $this->realUser()?->ulid;
    }

    public function currentRoles(): array
    {
        return $this->realIdentity()->roles ?? [];
    }

    public function allows(string $permission): bool
    {
        return $this->can($permission);
    }

    /** Forget the memo after the user's roles change within this request. */
    public function refresh(): void
    {
        $this->memoKey = null;
        $this->memo = null;
    }

    private function session(): ?Session
    {
        if (! $this->container->bound('session.store')) {
            return null;
        }

        /** @var Session */
        return $this->container->make('session.store');
    }
}
