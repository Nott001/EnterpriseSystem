<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Application\Auth\AuthSession;
use Modules\Identity\Application\Auth\SessionTimeouts;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Domain\Clock;
use Symfony\Component\HttpFoundation\Response;

/**
 * api.v1 group, after the session starts: ends a sign-in (pending or not) that has been idle too long or has
 * reached its absolute limit (SESS-03, ADR 021). The session row is deleted and the answer is
 * 401 SESSION_EXPIRED. Otherwise records this request as activity.
 */
final readonly class EnforceSessionTimeouts
{
    public function __construct(private Clock $clock, private SessionTimeouts $timeouts, private AuthSession $authSession) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            /** @var Response */
            return $next($request);
        }
        $session = $request->session();
        if ($session->get(SessionKeys::STAGE) === null) {
            /** @var Response */
            return $next($request);
        }

        $now = $this->clock->now()->getTimestamp();
        $started = $session->get(SessionKeys::STARTED_AT);
        $last = $session->get(SessionKeys::LAST_ACTIVITY_AT);
        $guardId = auth('web')->id();
        $userId = is_int($guardId) ? $guardId : (is_int($session->get(SessionKeys::PENDING_USER_ID)) ? $session->get(SessionKeys::PENDING_USER_ID) : null);

        $expired = ! is_int($started) || ! is_int($last)
            || $now - $last > $this->timeouts->idleSeconds($userId)
            || $now - $started > $this->timeouts->absoluteSeconds();
        if ($expired) {
            $this->authSession->end($session);
            throw new Unauthenticated('SESSION_EXPIRED', 'Your session expired. Sign in again to continue.', 'Your session expired.');
        }

        $session->put(SessionKeys::LAST_ACTIVITY_AT, $now);

        /** @var Response */
        return $next($request);
    }
}
