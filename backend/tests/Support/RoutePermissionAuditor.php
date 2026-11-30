<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Routing\Route;

/**
 * AC-01 route audit: every /api/v1 route must carry a `permission:*` middleware unless its
 * `METHOD uri` pair is listed in config('api.public_routes'). HEAD is implied by GET.
 */
final class RoutePermissionAuditor
{
    public const MARKERS = ['authenticated', 'auth.pending'];

    /**
     * @param  iterable<Route>  $routes
     * @param  list<string>  $publicRoutes
     * @return list<string>
     */
    public static function violations(iterable $routes, array $publicRoutes): array
    {
        $violations = [];
        foreach ($routes as $route) {
            $uri = ltrim($route->uri(), '/');
            if (! str_starts_with($uri, 'api/v1/') && $uri !== 'api/v1') {
                continue;
            }

            // A permission, or one of the identity markers: `authenticated` (any signed-in user, e.g. /auth/me)
            // and `auth.pending` (the MFA step of a sign-in). `reauth` alone is not enough.
            $guarded = array_filter(
                $route->gatherMiddleware(),
                static fn (mixed $m): bool => is_string($m)
                    && (str_starts_with($m, 'permission:') || in_array($m, self::MARKERS, true)),
            ) !== [];

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $pair = "{$method} {$uri}";
                if (! $guarded && ! in_array($pair, $publicRoutes, true)) {
                    $violations[] = $pair;
                }
            }
        }

        sort($violations);

        return array_values(array_unique($violations));
    }
}
