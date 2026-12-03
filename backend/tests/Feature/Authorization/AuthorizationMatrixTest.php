<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Database\Seeders\IdentitySeeder;
use Tests\Support\AuthorizationMatrix;
use Tests\Support\SignsIn;
use Tests\TestCase;

uses(SignsIn::class);

pest()->group('control:AC-01', 'control:AC-02', 'control:AC-06');

/**
 * Calls a matrix route the way its client does: upload routes (config api.upload_routes) take multipart, so
 * the media-type check doesn't answer 415 before authorization runs; every other route takes JSON.
 */
function matrixCall(TestCase $test, string $method, string $uri, string $path): TestResponse
{
    /** @var list<string> $uploads */
    $uploads = config('api.upload_routes', []);
    if (in_array($method.' '.ltrim($uri, '/'), $uploads, true)) {
        return $test->call($method, $path, [], [], ['file' => UploadedFile::fake()->create('x.png', 1, 'image/png')], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'multipart/form-data; boundary=matrix',
        ]);
    }

    return $test->json($method, $path, []);
}

// AC-01: server-side checks on every route, for every role. A denied call is exactly 403 FORBIDDEN; an
// allowed call may fail for business reasons (404, 409, 412, 422, 428) but never with 401 or 403.
it('enforces the seeded permission matrix on every permission route', function (string $role): void {
    $target = $this->makeUser(['EMPLOYEE'], ['username' => 'matrix.target', 'email' => 'target@example.test']);
    // Linked to an employee, as POS operators must be (ADR 040 item 3).
    $this->linkToEmployee($this->signInAs([$role]));
    $this->satisfyReauth();
    config(['rate-limits.mfa.per_minute' => 1000, 'rate-limits.api.per_minute' => 1000]);

    $granted = AuthorizationMatrix::permissionsOf($role);
    $routes = AuthorizationMatrix::permissionRoutes();
    $problems = [];
    foreach ($routes as $r) {
        $allowed = AuthorizationMatrix::allows($r['permissions'], $granted);
        $response = matrixCall($this, $r['method'], $r['uri'], AuthorizationMatrix::path($r['uri'], $target->ulid));
        $status = $response->getStatusCode();
        if ($r['uri'] === 'api/v1/users/{id}/view-as' && $status === 200) {
            // "View as" (ADR 040 item 6) switches the session to the target; leave it before the next route.
            $this->deleteJson('/api/v1/auth/view-as')->assertNoContent();
        }
        // Non-JSON answers (the audit CSV export streams text/csv) carry no problem code.
        $code = str_contains((string) $response->headers->get('Content-Type'), 'json') ? $response->json('code') : null;
        $label = "{$role} {$r['method']} {$r['uri']} → {$status} {$code}";
        if (! $allowed && ($status !== 403 || $code !== 'FORBIDDEN')) {
            $problems[] = "expected 403 FORBIDDEN: {$label}";
        }
        // An object-level refusal after the permission check passed (BOLA, AC-03) is not a permission failure:
        // the fixture terminal is not assigned to the caller, so the layout answers TERMINAL_NOT_ASSIGNED.
        $objectLevel = $status === 403 && in_array($code, AuthorizationMatrix::OBJECT_LEVEL_CODES, true);
        if ($allowed && in_array($status, [401, 403], true) && ! $objectLevel) {
            $problems[] = "expected access: {$label}";
        }
    }

    // Routes that need only a full sign-in are open to every role. Sign-out runs last.
    $marked = array_filter(AuthorizationMatrix::markerRoutes(), fn (array $r) => $r['marker'] === 'authenticated');
    usort($marked, fn (array $a, array $b) => str_ends_with($a['uri'], 'logout') <=> str_ends_with($b['uri'], 'logout'));
    foreach ($marked as $r) {
        $status = matrixCall($this, $r['method'], $r['uri'], '/'.$r['uri'])->getStatusCode();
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
    // One IP calls every route within a minute; the limiter itself is covered by RateLimitTest.
    config(['rate-limits.mfa.per_minute' => 1000, 'rate-limits.api.per_minute' => 1000]);
    $problems = [];
    foreach (AuthorizationMatrix::permissionRoutes() as $r) {
        $status = matrixCall($this, $r['method'], $r['uri'], AuthorizationMatrix::path($r['uri'], '01JD5Z8Q3N4M6P7R8S9T0V1W2X'))->getStatusCode();
        if ($status !== 401) {
            $problems[] = "{$r['method']} {$r['uri']} → {$status}";
        }
    }

    expect($problems)->toBe([]);
});
