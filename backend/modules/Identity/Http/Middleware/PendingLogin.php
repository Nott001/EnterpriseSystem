<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Symfony\Component\HttpFoundation\Response;

/** Route marker `auth.pending`: a sign-in whose password was accepted and which now needs the MFA code. */
final class PendingLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        $session = app('session.store');
        if ($session->get(SessionKeys::STAGE) !== SessionStage::PendingMfa->value || ! is_int($session->get(SessionKeys::PENDING_USER_ID))) {
            throw new AuthenticationException;
        }

        /** @var Response */
        return $next($request);
    }
}
