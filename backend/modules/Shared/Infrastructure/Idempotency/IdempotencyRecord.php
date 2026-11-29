<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Idempotency;

/** A stored idempotency key: in progress (status 0) or completed with the response to replay. */
final readonly class IdempotencyRecord
{
    public function __construct(
        public string $requestHash,
        public int $responseStatus,
        public string $responseBody,
    ) {}

    public function inProgress(): bool
    {
        return $this->responseStatus === IdempotencyStore::IN_PROGRESS;
    }
}
