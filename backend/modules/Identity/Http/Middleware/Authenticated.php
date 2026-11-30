<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Modules\Identity\Contracts\CurrentUser;
use Symfony\Component\HttpFoundation\Response;

/** Route marker `authenticated`: any signed-in user, no particular permission. */
final readonly class Authenticated
{
    public function __construct(private CurrentUser $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->current->identity() === null) {
            throw new AuthenticationException;
        }

        /** @var Response */
        return $next($request);
    }
}
