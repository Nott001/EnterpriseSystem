<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Application\PermissionChecker;
use Symfony\Component\HttpFoundation\Response;

/**
 * `permission:<code>[,<code>…]` (AC-01, AC-06): nobody signed in → 401 UNAUTHENTICATED; any listed
 * permission not granted → 403 FORBIDDEN.
 */
final class RequirePermission
{
    public function __construct(
        private readonly ActorResolver $actors,
        private readonly PermissionChecker $permissions,
    ) {}

    public function handle(Request $request, Closure $next, string ...$required): Response
    {
        if ($required === []) {
            throw new \LogicException('The permission middleware needs at least one permission code.');
        }

        if ($this->actors->currentUserUlid() === null) {
            throw new AuthenticationException;
        }

        foreach ($required as $permission) {
            if (! $this->permissions->allows($permission)) {
                throw new Forbidden;
            }
        }

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
