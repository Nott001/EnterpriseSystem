<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiProblem;
use App\Exceptions\ProblemDetailsRenderer;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\PreconditionRequired;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Ulid;
use Modules\Shared\Infrastructure\Idempotency\IdempotencyRecord;
use Modules\Shared\Infrastructure\Idempotency\IdempotencyStore;
use Modules\Shared\Infrastructure\Idempotency\RequestHash;
use Symfony\Component\HttpFoundation\Response;

/**
 * `idempotent` (02 §5): the handler runs at most once per (user, Idempotency-Key). A repeat with the same
 * request replays the stored response; a different request is 422; a repeat while the first is still running
 * is 409. Responses below 500 are stored; a 5xx releases the key so the client can retry.
 */
final class EnforceIdempotency
{
    public const HEADER = 'Idempotency-Key';

    public const REPLAYED_HEADER = 'Idempotent-Replayed';

    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private readonly ActorResolver $actors,
        private readonly IdempotencyStore $store,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->headers->get(self::HEADER));
        if ($key === '') {
            throw new PreconditionRequired('IDEMPOTENCY_KEY_REQUIRED', 'Send an Idempotency-Key header with this request.');
        }
        if (preg_match(self::UUID, $key) !== 1 && ! Ulid::isValid($key)) {
            throw ApiProblem::idempotencyKeyInvalid();
        }

        $user = $this->actors->currentUserUlid();
        if ($user === null) {
            throw new AuthenticationException;
        }

        $method = $request->getMethod();
        $path = '/'.ltrim($request->path(), '/');
        $hash = RequestHash::compute($method, $path, $request->getContent());

        $existing = $this->store->claim($user, $key, $method, $path, $hash);
        if ($existing !== null) {
            return $this->answerExisting($existing, $hash);
        }

        try {
            /** @var Response $response */
            $response = $next($request);
        } catch (\Throwable $e) {
            $this->store->release($user, $key);

            throw $e;
        }

        if ($response->getStatusCode() >= 500) {
            $this->store->release($user, $key);
        } else {
            $this->store->complete($user, $key, $response->getStatusCode(), self::storableBody($response));
        }

        return $response;
    }

    private function answerExisting(IdempotencyRecord $existing, string $hash): Response
    {
        if (! hash_equals($existing->requestHash, $hash)) {
            throw new DomainRuleViolation('IDEMPOTENCY_KEY_REUSED', 'This Idempotency-Key was already used for a different request.');
        }

        if ($existing->inProgress()) {
            throw new Conflict('IDEMPOTENCY_IN_PROGRESS', 'This request is still being processed. Wait a moment, then check the result.');
        }

        $status = $existing->responseStatus;
        $content = $existing->responseBody === 'null' ? '' : $existing->responseBody;
        $contentType = $status >= 400 ? ProblemDetailsRenderer::CONTENT_TYPE : 'application/json; charset=utf-8';

        return new Response($content, $status, ['Content-Type' => $contentType, self::REPLAYED_HEADER => 'true']);
    }

    /** The API answers in JSON; an empty or non-JSON body is stored as JSON null (replayed as no body). */
    private static function storableBody(Response $response): string
    {
        $content = $response->getContent();

        return is_string($content) && $content !== '' && json_validate($content) ? $content : 'null';
    }
}
