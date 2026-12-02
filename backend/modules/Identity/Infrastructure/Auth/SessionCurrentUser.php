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

/**
 * The signed-in user from the session guard. Also the real ActorResolver and PermissionChecker, so every
 * `permission:` route and every audit row sees the same user.
 *
 * Nobody is signed in while the sign-in waits for MFA. In the password-change and MFA-enrolment stages the
 * user is known; EnforceAuthStage limits which routes they may call.
 */
final class SessionCurrentUser implements ActorResolver, CurrentUser, PermissionChecker
{
    private ?string $memoKey = null;

    private ?UserIdentity $memo = null;

    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Container $container,
        private readonly RoleRepository $roles,
    ) {}

    public function identity(): ?UserIdentity
    {
        $user = $this->auth->guard('web')->user();
        $stage = $this->stage();
        if (! $user instanceof UserRecord || ! $user->isActive() || $stage === null || $stage === SessionStage::PendingMfa) {
            return null;
        }

        $terminal = $this->session()?->get(SessionKeys::TERMINAL_ULID);
        $terminal = is_string($terminal) ? $terminal : null;
        $key = $user->id.':'.$user->version.':'.$terminal;
        if ($this->memoKey !== $key) {
            $this->memo = new UserIdentity(
                $user->ulid,
                $user->username,
                $user->display_name,
                array_map(fn ($r) => $r->code, $this->roles->rolesOf($user->id)),
                $this->roles->permissionsOf($user->id),
                $user->employee_ulid,
                $terminal,
            );
            $this->memoKey = $key;
        }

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

    public function currentUserUlid(): ?string
    {
        return $this->identity()?->ulid;
    }

    public function currentRoles(): array
    {
        return $this->identity()->roles ?? [];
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
