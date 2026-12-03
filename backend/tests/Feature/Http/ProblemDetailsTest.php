<?php

declare(strict_types=1);

use App\Exceptions\ProblemDetailsRenderer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\Exceptions\Locked;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\Exceptions\PreconditionRequired;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Application\PermissionChecker;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Ulid;
use Modules\Shared\Infrastructure\NullActorResolver;
use Tests\Feature\Http\Support\AllowListPermissionChecker;
use Tests\Feature\Http\Support\HttpTestDoubles;

pest()->group('control:VAL-01');

beforeEach(function (): void {
    HttpTestDoubles::signIn($this->app);
});

it('renders a domain rule violation as RFC 9457 problem details with a trace id', function (): void {
    $response = $this->getJson('/api/v1/_test/domain-error');

    $response->assertStatus(422)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertExactJson([
            'type' => 'https://erp.example.test/problems/sample-rule',
            'title' => 'This action breaks a business rule.',
            'status' => 422,
            'detail' => 'Sample rule broken.',
            'instance' => '/api/v1/_test/domain-error',
            'code' => 'SAMPLE_RULE',
            'trace_id' => $response->headers->get('X-Trace-Id'),
        ]);

    expect(Ulid::isValid((string) $response->json('trace_id')))->toBeTrue();
});

it('hides internals of unexpected errors behind a generic 500', function (): void {
    config(['logging.default' => 'null']);
    expect(config('app.debug'))->toBeFalse();

    $response = $this->getJson('/api/v1/_test/boom');

    $response->assertStatus(500)->assertHeader('Content-Type', 'application/problem+json');
    expect(array_keys($response->json()))->toBe(['type', 'title', 'status', 'detail', 'instance', 'code', 'trace_id'])
        ->and($response->json('code'))->toBe('INTERNAL_ERROR')
        ->and($response->json('title'))->toBe('Something went wrong.')
        ->and($response->json('detail'))->toBe('Please try again. If it keeps happening, contact support with the trace ID.')
        ->and($response->json('trace_id'))->toBe($response->headers->get('X-Trace-Id'));

    $raw = (string) $response->getContent();
    foreach (['secret internals', 'RuntimeException', '.php', '#0'] as $leak) {
        expect($raw)->not->toContain($leak);
    }
});

it('hides internals even when debug mode is on', function (): void {
    config(['app.debug' => true, 'logging.default' => 'null']);

    $raw = (string) $this->getJson('/api/v1/_test/boom')->assertStatus(500)->getContent();

    expect($raw)->not->toContain('secret internals')->not->toContain('.php');
});

it('logs an unexpected error with its trace id', function (): void {
    $log = storage_path('framework/testing-problem-'.bin2hex(random_bytes(4)).'.log');
    config(['logging.default' => 'json', 'logging.channels.json.handler_with.stream' => $log]);
    app('log')->forgetChannel('json');

    try {
        $traceId = $this->getJson('/api/v1/_test/boom')->headers->get('X-Trace-Id');
        $lines = array_filter(explode("\n", (string) file_get_contents($log)));
        $records = array_map(fn (string $l): array => json_decode($l, true, 512, JSON_THROW_ON_ERROR), $lines);
        $errors = array_values(array_filter($records, fn (array $r): bool => $r['level_name'] === 'ERROR'));

        expect($errors)->toHaveCount(1)
            ->and($errors[0]['context']['trace_id'])->toBe($traceId);
    } finally {
        @unlink($log);
    }
});

it('returns 404 NOT_FOUND problem details for an unknown path', function (): void {
    $response = $this->getJson('/api/v1/no-such-thing');

    $response->assertStatus(404)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'NOT_FOUND')
        ->assertJsonPath('type', 'https://erp.example.test/problems/not-found')
        ->assertJsonPath('instance', '/api/v1/no-such-thing')
        ->assertJsonPath('trace_id', $response->headers->get('X-Trace-Id'));
});

it('returns 405 METHOD_NOT_ALLOWED for a wrong method', function (): void {
    $this->deleteJson('/api/v1/health')
        ->assertStatus(405)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'METHOD_NOT_ALLOWED');
});

it('returns 401 UNAUTHENTICATED when nobody is signed in on a permission route', function (): void {
    $this->app->forgetInstance(ActorResolver::class);
    $this->app->singleton(ActorResolver::class, NullActorResolver::class);

    $this->getJson('/api/v1/_test/domain-error')
        ->assertStatus(401)
        ->assertJsonPath('code', 'UNAUTHENTICATED')
        ->assertJsonPath('title', 'You need to sign in.');
});

it('returns 403 FORBIDDEN when the actor lacks the permission', function (): void {
    $this->app->instance(
        PermissionChecker::class,
        new AllowListPermissionChecker([]),
    );

    $this->getJson('/api/v1/_test/domain-error')
        ->assertStatus(403)
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('maps each platform exception to its status and code', function (Throwable $e, int $status, string $code): void {
    $request = Request::create('/api/v1/anything', 'GET');
    $request->attributes->set('trace_id', '01JD5Z8Q3N4M6P7R8S9T0V1W2Y');

    $response = app(ProblemDetailsRenderer::class)->render($e, $request);
    $body = json_decode((string) $response->getContent(), true);

    expect($response->getStatusCode())->toBe($status)
        ->and($body['code'])->toBe($code)
        ->and($body['status'])->toBe($status)
        ->and($body['trace_id'])->toBe('01JD5Z8Q3N4M6P7R8S9T0V1W2Y')
        ->and($response->headers->get('Content-Type'))->toBe('application/problem+json');
})->with([
    'not found' => [new NotFound, 404, 'NOT_FOUND'],
    'model not found' => [new ModelNotFoundException, 404, 'NOT_FOUND'],
    'forbidden' => [new Forbidden, 403, 'FORBIDDEN'],
    'authorization' => [new AuthorizationException, 403, 'FORBIDDEN'],
    'authentication' => [new AuthenticationException, 401, 'UNAUTHENTICATED'],
    'conflict' => [new Conflict('SHIFT_ALREADY_OPEN'), 409, 'SHIFT_ALREADY_OPEN'],
    'precondition failed' => [new PreconditionFailed, 412, 'ETAG_MISMATCH'],
    'precondition required' => [new PreconditionRequired('IF_MATCH_REQUIRED'), 428, 'IF_MATCH_REQUIRED'],
    'invalid query parameter' => [new InvalidQueryParameter, 400, 'INVALID_QUERY_PARAMETER'],
    'csrf' => [new TokenMismatchException, 419, 'CSRF_TOKEN_MISMATCH'],
    'throttle' => [new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 42]), 429, 'RATE_LIMITED'],
    'domain' => [new DomainRuleViolation('PAYRUN_SOD_VIOLATION', 'Preparer cannot approve.'), 422, 'PAYRUN_SOD_VIOLATION'],
    'unexpected' => [new LogicException('nope'), 500, 'INTERNAL_ERROR'],
]);

it('sends Retry-After on 429', function (): void {
    $request = Request::create('/api/v1/anything', 'GET');
    $e = new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 42]);

    $response = app(ProblemDetailsRenderer::class)->render($e, $request);

    expect($response->headers->get('Retry-After'))->toBe('42');
});

it('pluralises the validation detail', function (int $count, string $detail): void {
    $fields = array_fill_keys(array_map(fn (int $i): string => "f{$i}", range(1, $count)), 'required');
    $e = ValidationException::withMessages(array_map(fn () => ['Required.'], $fields));
    $request = Request::create('/api/v1/x', 'POST');

    $body = json_decode((string) app(ProblemDetailsRenderer::class)->render($e, $request)->getContent(), true);

    expect($body['status'])->toBe(422)
        ->and($body['code'])->toBe('VALIDATION_FAILED')
        ->and($body['title'])->toBe('Your request has invalid fields.')
        ->and($body['detail'])->toBe($detail)
        ->and($body['errors'])->toHaveCount($count)
        ->and($body['trace_id'])->toBeString();
})->with([[1, '1 field needs attention.'], [2, '2 fields need attention.']]);

it('renders Unauthenticated and Locked with their own code, title and headers', function (): void {
    $request = Request::create('/api/v1/auth/login', 'POST');
    $renderer = app(ProblemDetailsRenderer::class);

    $invalid = $renderer->render(new Unauthenticated('AUTH_INVALID_CREDENTIALS', 'Check your username and password and try again.', 'Invalid username or password.'), $request);
    $locked = $renderer->render(new Locked('AUTH_LOCKED', 'Try again in 15 minutes.', 900, 'Your account is locked.'), $request);
    $invalidBody = json_decode((string) $invalid->getContent(), true);
    $lockedBody = json_decode((string) $locked->getContent(), true);

    expect($invalid->getStatusCode())->toBe(401)
        ->and($invalidBody['code'])->toBe('AUTH_INVALID_CREDENTIALS')
        ->and($invalidBody['title'])->toBe('Invalid username or password.')
        ->and($locked->getStatusCode())->toBe(423)
        ->and($locked->headers->get('Retry-After'))->toBe('900')
        ->and($lockedBody['title'])->toBe('Your account is locked.');
});

it('passes field errors from a business-rule violation through', function (): void {
    $e = new DomainRuleViolation('PASSWORD_POLICY', 'Choose a different password.', ['errors' => ['password' => ['Use at least 12 characters.']]]);
    $body = json_decode((string) app(ProblemDetailsRenderer::class)->render($e, Request::create('/x', 'POST'))->getContent(), true);

    expect($body['code'])->toBe('PASSWORD_POLICY')
        ->and($body['errors'])->toBe(['password' => ['Use at least 12 characters.']]);
});

it('adds a problems list for domain rules that carry one, dropping malformed entries', function (): void {
    $request = Request::create('/api/v1/catalog/profiles/x/publish', 'POST');
    $e = new DomainRuleViolation('CATALOG_PUBLISH_INVALID', 'Fix 2 problems before publishing.', ['problems' => [
        ['path' => 'pages', 'message' => 'Add at least one subpage.'],
        ['path' => 'profile.theme_color', 'message' => 'Low contrast.', 'code' => 'CATALOG_THEME_CONTRAST'],
        ['path' => 7, 'message' => 'bad'],
        'junk',
    ]]);

    $body = json_decode((string) app(ProblemDetailsRenderer::class)->render($e, $request)->getContent(), true);

    expect($body['problems'])->toBe([
        ['path' => 'pages', 'message' => 'Add at least one subpage.'],
        ['path' => 'profile.theme_color', 'message' => 'Low contrast.', 'code' => 'CATALOG_THEME_CONTRAST'],
    ])->and(array_keys($body))->toBe(['type', 'title', 'status', 'detail', 'instance', 'code', 'problems', 'trace_id']);
});

it('adds extension members a use case returns, never over the standard members', function (): void {
    $e = new Conflict('PRICE_CHANGED', 'The prices changed.', ['extensions' => [
        'quote' => ['amount_due_centavos' => 12_300], 'code' => 'HIJACK', 'status' => 200, 7 => 'junk',
    ]]);
    $body = json_decode((string) app(ProblemDetailsRenderer::class)->render($e, Request::create('/api/v1/pos/sales', 'POST'))->getContent(), true);

    expect($body['code'])->toBe('PRICE_CHANGED')->and($body['status'])->toBe(409)
        ->and($body['quote'])->toBe(['amount_due_centavos' => 12_300])
        ->and(array_keys($body))->toBe(['type', 'title', 'status', 'detail', 'instance', 'code', 'quote', 'trace_id']);
});
