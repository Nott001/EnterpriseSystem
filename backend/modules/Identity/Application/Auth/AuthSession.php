<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Shared\Domain\Clock;

/**
 * The sign-in state kept in the server-side session (ADR 018, SESS-02). Every change of who is signed in, or
 * of how far the sign-in has got, regenerates the session ID and the CSRF token.
 */
final readonly class AuthSession
{
    public function __construct(private AuthFactory $auth, private Clock $clock) {}

    /** Password accepted, MFA still due: nobody is signed in yet; only the pending user ID is kept. */
    public function beginPendingMfa(Session $session, UserRecord $user): void
    {
        $this->reset($session);
        $now = $this->clock->now()->getTimestamp();
        $session->put(SessionKeys::STAGE, SessionStage::PendingMfa->value);
        $session->put(SessionKeys::PENDING_USER_ID, $user->id);
        $session->put(SessionKeys::STARTED_AT, $now);
        $session->put(SessionKeys::LAST_ACTIVITY_AT, $now);
    }

    /**
     * Signs the user into the guard in the given stage. Keeps the start time of a pending sign-in (the
     * absolute timeout counts from the password step).
     */
    public function signIn(Session $session, UserRecord $user, SessionStage $stage): void
    {
        $now = $this->clock->now()->getTimestamp();
        $startedAt = $session->get(SessionKeys::STAGE) === SessionStage::PendingMfa->value
            && $session->get(SessionKeys::PENDING_USER_ID) === $user->id
            && is_int($session->get(SessionKeys::STARTED_AT))
            ? $session->get(SessionKeys::STARTED_AT)
            : $now;

        $this->reset($session);
        $this->guard()->login($user);
        $session->put(SessionKeys::STAGE, $stage->value);
        $session->put(SessionKeys::STARTED_AT, $startedAt);
        $session->put(SessionKeys::LAST_ACTIVITY_AT, $now);
        $session->regenerate(true);
    }

    public function setStage(Session $session, SessionStage $stage): void
    {
        $session->put(SessionKeys::STAGE, $stage->value);
        $session->regenerate(true);
    }

    public function pendingUserId(Session $session): ?int
    {
        $id = $session->get(SessionKeys::PENDING_USER_ID);

        return $session->get(SessionKeys::STAGE) === SessionStage::PendingMfa->value && is_int($id) ? $id : null;
    }

    public function stage(Session $session): ?SessionStage
    {
        $value = $session->get(SessionKeys::STAGE);

        return is_string($value) ? SessionStage::tryFrom($value) : null;
    }

    /** Signs out and destroys the session row (SESS-02, SESS-04); the request continues with an empty session. */
    public function end(Session $session): void
    {
        $guard = $this->guard();
        if ($guard->user() !== null) {
            $guard->logout();
        }
        $this->guard()->forgetUser();
        $session->invalidate();
    }

    public function grantReauth(Session $session, int $until): void
    {
        $session->put(SessionKeys::REAUTH_UNTIL, $until);
    }

    /** Drops any earlier sign-in state (including a step-up) and starts a new session ID. */
    private function reset(Session $session): void
    {
        $guard = $this->guard();
        if ($guard->user() !== null) {
            $guard->logout();
        }
        $guard->forgetUser();
        $session->flush();
        $session->regenerate(true);
    }

    private function guard(): StatefulGuard&SessionGuard
    {
        /** @var StatefulGuard&SessionGuard */
        return $this->auth->guard('web');
    }
}
