<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;

/**
 * AC-01 harness: every `permission:` route × every seeded role. Expected access comes from the seeded
 * matrix (iam_role_permissions), so later specs extend coverage by adding routes and seeders, not test rows.
 */
final class AuthorizationMatrix
{
    /** 403 codes that mean "permitted, but not this object" (ADR 029 item 13); the matrix still requires FORBIDDEN for a missing permission. */
    public const OBJECT_LEVEL_CODES = ['TERMINAL_NOT_ASSIGNED', 'TERMINAL_OUT_OF_SCOPE'];

    /**
     * @return list<array{method: string, uri: string, permissions: list<string>}>
     */
    public static function permissionRoutes(): array
    {
        $rows = [];
        foreach (RouteFacade::getRoutes() as $route) {
            /** @var Route $route */
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/v1/')) {
                continue;
            }
            $permissions = [];
            foreach ($route->gatherMiddleware() as $m) {
                if (is_string($m) && str_starts_with($m, 'permission:')) {
                    array_push($permissions, ...explode(',', substr($m, strlen('permission:'))));
                }
            }
            if ($permissions === []) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $rows[] = ['method' => $method, 'uri' => $uri, 'permissions' => array_values(array_unique($permissions))];
            }
        }

        return $rows;
    }

    /**
     * Routes guarded only by an identity marker (no permission).
     *
     * @return list<array{method: string, uri: string, marker: string}>
     */
    public static function markerRoutes(): array
    {
        $rows = [];
        foreach (RouteFacade::getRoutes() as $route) {
            /** @var Route $route */
            $middleware = $route->gatherMiddleware();
            if (! str_starts_with($route->uri(), 'api/v1/')
                || array_filter($middleware, fn ($m) => is_string($m) && str_starts_with($m, 'permission:')) !== []) {
                continue;
            }
            foreach (RoutePermissionAuditor::MARKERS as $marker) {
                if (in_array($marker, $middleware, true)) {
                    foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                        $rows[] = ['method' => $method, 'uri' => $route->uri(), 'marker' => $marker];
                    }
                }
            }
        }

        return $rows;
    }

    /**
     * True when every guard item is granted; an item "a|b" needs either (RequirePermission).
     *
     * @param  list<string>  $required
     * @param  list<string>  $granted
     */
    public static function allows(array $required, array $granted): bool
    {
        foreach ($required as $item) {
            if (array_intersect(explode('|', $item), $granted) === []) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    public static function permissionsOf(string $role): array
    {
        /** @var list<string> */
        return DB::table('iam_role_permissions as rp')
            ->join('iam_roles as r', 'r.id', '=', 'rp.role_id')
            ->join('iam_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('r.code', $role)->pluck('p.code')->all();
    }

    /** Fills route parameters ({id}, {anything}) with the fixture ULID. */
    public static function path(string $uri, string $fixtureUlid): string
    {
        // Numeric parameters (a profile's {version}) take 1; every other parameter takes the fixture ULID.
        $uri = str_replace('{version}', '1', $uri);

        return '/'.preg_replace('/\{[^}]+\}/', $fixtureUlid, $uri);
    }
}
