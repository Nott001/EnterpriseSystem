<?php

declare(strict_types=1);

use Modules\Identity\Database\Seeders\IdentitySeeder;
use Tests\Support\AuthorizationMatrix;
use Tests\Support\SignsIn;

uses(SignsIn::class);

// AC-01: server-side checks on every route, for every role. A denied call is exactly 403 FORBIDDEN; an
// allowed call may fail for business reasons (404, 409, 412, 422, 428) but never with 401 or 403.
it('enforces the seeded permission matrix on every permission route', function (string $role): void {
    $target = $this->makeUser(['EMPLOYEE'], ['username' => 'matrix.target', 'email' => 'target@example.test']);
    $this->signInAs([$role]);
    $this->satisfyReauth();
    config(['rate-limits.mfa.per_minute' => 1000, 'rate-limits.api.per_minute' => 1000]);

    $granted = AuthorizationMatrix::permissionsOf($role);
    $routes = AuthorizationMatrix::permissionRoutes();
    $problems = [];
    foreach ($routes as $r) {
        $allowed = array_diff($r['permissions'], $granted) === [];
        $response = $this->json($r['method'], AuthorizationMatrix::path($r['uri'], $target->ulid), []);
        $status = $response->getStatusCode();
        // Non-JSON answers (the audit CSV export streams text/csv) carry no problem code.
        $code = str_contains((string) $response->headers->get('Content-Type'), 'json') ? $response->json('code') : null;
        $label = "{$role} {$r['method']} {$r['uri']} → {$status} {$code}";
        if (! $allowed && ($status !== 403 || $code !== 'FORBIDDEN')) {
            $problems[] = "expected 403 FORBIDDEN: {$label}";
        }
        if ($allowed && in_array($status, [401, 403], true)) {
            $problems[] = "expected access: {$label}";
        }
    }

    // Routes that need only a full sign-in are open to every role. Sign-out runs last.
    $marked = array_filter(AuthorizationMatrix::markerRoutes(), fn (array $r) => $r['marker'] === 'authenticated');
    usort($marked, fn (array $a, array $b) => str_ends_with($a['uri'], 'logout') <=> str_ends_with($b['uri'], 'logout'));
    foreach ($marked as $r) {
        $status = $this->json($r['method'], '/'.$r['uri'], [])->getStatusCode();
        if (in_array($status, [401, 403], true)) {
            $problems[] = "expected access: {$role} {$r['method']} {$r['uri']} → {$status}";
        }
    }

    expect(count($routes) + count($marked))->toBeGreaterThanOrEqual(22)
        ->and($problems)->toBe([]);
})->with(array_keys(IdentitySeeder::ROLES));

it('answers 401 on every marker route when nobody is signed in', function (): void {
    $routes = AuthorizationMatrix::markerRoutes();
    $problems = [];
    foreach ($routes as $r) {
        $status = $this->json($r['method'], '/'.$r['uri'], [])->getStatusCode();
        if ($status !== 401) {
            $problems[] = "{$r['method']} {$r['uri']} ({$r['marker']}) → {$status}";
        }
    }

    expect($routes)->not->toBe([])->and($problems)->toBe([]);
});

it('answers 401 on every permission route when nobody is signed in', function (): void {
    $problems = [];
    foreach (AuthorizationMatrix::permissionRoutes() as $r) {
        $status = $this->json($r['method'], AuthorizationMatrix::path($r['uri'], '01JD5Z8Q3N4M6P7R8S9T0V1W2X'), [])->getStatusCode();
        if ($status !== 401) {
            $problems[] = "{$r['method']} {$r['uri']} → {$status}";
        }
    }

    expect($problems)->toBe([]);
});
