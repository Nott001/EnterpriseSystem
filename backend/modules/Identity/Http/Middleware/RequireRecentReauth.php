<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Domain\Clock;
use Symfony\Component\HttpFoundation\Response;

/** Alias `reauth`: the action needs a password or TOTP confirmation within the last 10 minutes (AUTH-07). */
final readonly class RequireRecentReauth
{
    public const VALID_SECONDS = 600;

    public function __construct(private Clock $clock) {}

    public function handle(Request $request, Closure $next): Response
    {
        $until = app('session.store')->get(SessionKeys::REAUTH_UNTIL);
        if (! is_int($until) || $until <= $this->clock->now()->getTimestamp()) {
            throw new Unauthenticated('REAUTH_REQUIRED', 'Enter your password or authenticator code to continue.', "Confirm it's you.");
        }

        /** @var Response */
        return $next($request);
    }
}
