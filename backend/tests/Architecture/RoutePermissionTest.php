<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\Support\RoutePermissionAuditor;

pest()->group('control:AC-01');

// AC-01: every /api/v1 route carries a permission middleware unless it is listed as public.
it('finds no API route without a permission', function (): void {
    expect(RoutePermissionAuditor::violations(RouteFacade::getRoutes(), config('api.public_routes')))->toBe([]);
});

it('reports an API route that has no permission middleware', function (): void {
    $routes = new RouteCollection;
    foreach (RouteFacade::getRoutes() as $route) {
        $routes->add($route);
    }
    $routes->add((new Route(['GET', 'HEAD'], 'api/v1/naked', fn () => 'x'))->middleware('api.v1'));
    $routes->add((new Route(['POST'], 'api/v1/guarded', fn () => 'x'))->middleware(['api.v1', 'permission:x.write']));
    $routes->add(new Route(['GET'], 'up', fn () => 'x'));

    expect(RoutePermissionAuditor::violations($routes, config('api.public_routes')))->toBe(['GET api/v1/naked']);
});

it('does not accept a public listing for a different method', function (): void {
    $routes = new RouteCollection;
    $routes->add((new Route(['DELETE'], 'api/v1/health', fn () => 'x'))->middleware('api.v1'));

    expect(RoutePermissionAuditor::violations($routes, ['GET api/v1/health']))->toBe(['DELETE api/v1/health']);
});

it('accepts the identity markers authenticated and auth.pending, but not reauth alone', function (): void {
    $routes = new RouteCollection;
    $routes->add((new Route(['GET'], 'api/v1/auth/me', fn () => 'x'))->middleware(['api.v1', 'authenticated']));
    $routes->add((new Route(['POST'], 'api/v1/auth/mfa/verify', fn () => 'x'))->middleware(['api.v1', 'auth.pending']));
    $routes->add((new Route(['DELETE'], 'api/v1/me/mfa', fn () => 'x'))->middleware(['api.v1', 'reauth']));

    expect(RoutePermissionAuditor::violations($routes, []))->toBe(['DELETE api/v1/me/mfa']);
});
