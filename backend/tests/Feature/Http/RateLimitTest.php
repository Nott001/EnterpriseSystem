<?php

declare(strict_types=1);

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Http\Support\HttpTestDoubles;

pest()->group('control:VAL-07');

/**
 * @return list<Limit>
 */
function limitsFor(string $name, Request $request): array
{
    $limiter = RateLimiter::limiter($name);
    expect($limiter)->not->toBeNull();

    $result = $limiter($request);

    return is_array($result) ? $result : [$result];
}

it('answers the 121st authenticated request in a minute with 429 RATE_LIMITED and Retry-After', function (): void {
    HttpTestDoubles::signIn($this->app);

    for ($i = 1; $i <= 120; $i++) {
        $this->getJson('/api/v1/health')->assertOk();
    }

    $response = $this->getJson('/api/v1/health');

    $response->assertStatus(429)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'RATE_LIMITED');
    expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0)->toBeLessThanOrEqual(60);
});

it('defines each named limiter with the configured numbers', function (string $name, array $expected): void {
    HttpTestDoubles::signIn($this->app);
    $request = Request::create('/api/v1/x', 'POST', ['username' => 'Cashier.One']);

    $limits = limitsFor($name, $request);

    expect(array_map(fn (Limit $l): array => [$l->maxAttempts, $l->decaySeconds], $limits))->toBe($expected);
})->with([
    'login' => ['login', [[5, 60], [20, 60]]],
    'mfa' => ['mfa', [[5, 60]]],
    'password-reset' => ['password-reset', [[5, 60]]],
    'api' => ['api', [[120, 60]]],
    'pos-sale' => ['pos-sale', [[60, 60]]],
    'exports' => ['exports', [[10, 3600]]],
    'uploads' => ['uploads', [[20, 3600]]],
]);

it('reads the numbers from config', function (): void {
    config(['rate-limits.api.per_minute' => 7, 'rate-limits.exports.per_hour' => 3]);
    $request = Request::create('/api/v1/x');

    expect(limitsFor('api', $request)[0]->maxAttempts)->toBe(7)
        ->and(limitsFor('exports', $request)[0]->maxAttempts)->toBe(3);
});

it('keys limits by user when signed in and by IP otherwise', function (): void {
    $request = Request::create('/api/v1/x', 'POST', ['username' => 'Cashier.One'], server: ['REMOTE_ADDR' => '10.1.2.3']);

    expect(limitsFor('api', $request)[0]->key)->toBe('ip:10.1.2.3');

    HttpTestDoubles::signIn($this->app);
    expect(limitsFor('api', $request)[0]->key)->toBe('user:01JD5Z8Q3N4M6P7R8S9T0V1W2X')
        ->and(limitsFor('password-reset', $request)[0]->key)->toBe('ip:10.1.2.3')
        ->and(array_map(fn (Limit $l): string => $l->key, limitsFor('login', $request)))
        ->toBe(['user-ip:cashier.one|10.1.2.3', 'ip:10.1.2.3']);
});

it('keys the POS sale limiter by terminal when one is known', function (): void {
    HttpTestDoubles::signIn($this->app);
    $request = Request::create('/api/v1/pos/sales', 'POST');

    expect(limitsFor('pos-sale', $request)[0]->key)->toBe('user:01JD5Z8Q3N4M6P7R8S9T0V1W2X');

    $request->attributes->set('terminal_ulid', '01JD5Z8Q3N4M6P7R8S9T0V1W2Z');
    expect(limitsFor('pos-sale', $request)[0]->key)->toBe('terminal:01JD5Z8Q3N4M6P7R8S9T0V1W2Z');
});
