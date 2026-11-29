<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A platform-level HTTP problem (malformed JSON, wrong content type, not ready, bad idempotency key)
 * that has no Shared exception of its own. Rendered by ProblemDetailsRenderer; never reported.
 */
final class ApiProblem extends \RuntimeException
{
    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        public readonly string $title,
        public readonly string $detail,
        public readonly array $headers = [],
    ) {
        parent::__construct($detail);
    }

    public static function unsupportedMediaType(): self
    {
        return new self(415, 'UNSUPPORTED_MEDIA_TYPE', 'Send the request as JSON.', 'Use Content-Type: application/json for request bodies.');
    }

    public static function malformedJson(string $detail = 'The request body is not valid JSON.'): self
    {
        return new self(400, 'MALFORMED_JSON', 'Your request could not be read.', $detail);
    }

    public static function idempotencyKeyInvalid(): self
    {
        return new self(400, 'IDEMPOTENCY_KEY_INVALID', 'The Idempotency-Key header is invalid.', 'Use a UUID or a ULID as the Idempotency-Key.');
    }

    /**
     * @param  list<string>  $failedChecks
     */
    public static function notReady(array $failedChecks): self
    {
        return new self(503, 'NOT_READY', 'The service is not ready.', 'These checks failed: '.implode(', ', $failedChecks).'.');
    }
}
