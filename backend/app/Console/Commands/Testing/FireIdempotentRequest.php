<?php

declare(strict_types=1);

namespace App\Console\Commands\Testing;

use App\Http\Middleware\EnforceIdempotency;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\PermissionChecker;

/**
 * Testing only (disabled in every other environment): sends one `POST /api/v1/_test/idempotent` through the
 * HTTP kernel as a fixed test actor and prints {status, replayed, body} as JSON. The concurrency test runs
 * two of these in parallel processes with the same key.
 */
final class FireIdempotentRequest extends Command
{
    public const TEST_ACTOR_ULID = '01JD5Z8Q3N4M6P7R8S9T0V1W2X';

    private const DEFAULT_BODY = '{"a":1}';

    protected $signature = 'test:fire-idempotent {key : Idempotency-Key} {--hold-ms=0 : Keep the handler running this long} {--body= : JSON body, default a=1 object}';

    protected $description = 'Testing only: fire one idempotent request through the HTTP kernel.';

    protected $hidden = true;

    public function isEnabled(): bool
    {
        return app()->environment('testing');
    }

    public function handle(Kernel $kernel): int
    {
        if (! $this->isEnabled()) {
            $this->error('test:fire-idempotent runs only in the testing environment.');

            return self::FAILURE;
        }

        $this->laravel->instance(ActorResolver::class, new class implements ActorResolver
        {
            public function currentUserUlid(): string
            {
                return FireIdempotentRequest::TEST_ACTOR_ULID;
            }

            public function currentRoles(): array
            {
                return ['TESTER'];
            }
        });
        $this->laravel->instance(PermissionChecker::class, new class implements PermissionChecker
        {
            public function allows(string $permission): bool
            {
                return $permission === 'test.sample';
            }
        });
        $key = $this->argument('key');
        $body = $this->option('body');
        $holdMs = $this->option('hold-ms');
        config(['testing.idempotent_hold_ms' => is_numeric($holdMs) ? (int) $holdMs : 0]);

        $request = Request::create('/api/v1/_test/idempotent', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_IDEMPOTENCY_KEY' => is_string($key) ? $key : '',
        ], is_string($body) && $body !== '' ? $body : self::DEFAULT_BODY);

        $response = $kernel->handle($request);
        $this->line((string) json_encode([
            'status' => $response->getStatusCode(),
            'replayed' => $response->headers->get(EnforceIdempotency::REPLAYED_HEADER) === 'true',
            'body' => json_decode((string) $response->getContent(), true),
        ]));
        $kernel->terminate($request, $response);

        return self::SUCCESS;
    }
}
