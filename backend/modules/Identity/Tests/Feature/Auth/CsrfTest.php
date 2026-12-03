<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

pest()->group('control:SESS-05');

it('sets the XSRF-TOKEN and __Host-session cookies with the SESS-01 attributes', function (): void {
    $response = $this->getJson('/api/v1/auth/csrf')->assertNoContent();

    $session = $response->getCookie('__Host-session', false);
    $xsrf = $response->getCookie('XSRF-TOKEN', false);
    expect($session)->not->toBeNull()
        ->and($session->isSecure())->toBeTrue()
        ->and($session->isHttpOnly())->toBeTrue()
        ->and($session->getSameSite())->toBe('lax')
        ->and($session->getPath())->toBe('/')
        ->and($session->getDomain())->toBeNull()
        ->and($xsrf)->not->toBeNull()
        ->and($xsrf->isSecure())->toBeTrue()
        ->and($xsrf->isHttpOnly())->toBeFalse()
        ->and($xsrf->getSameSite())->toBe('lax')
        ->and($xsrf->getPath())->toBe('/');
});

it('rejects a state-changing request without the CSRF header with 419', function (): void {
    // The framework skips CSRF checks under unit tests; this subclass turns them back on.
    $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });

    $this->postJson('/api/v1/auth/login', ['username' => 'someone', 'password' => 'whatever it is'])
        ->assertStatus(419)->assertJsonPath('code', 'CSRF_TOKEN_MISMATCH');
});
