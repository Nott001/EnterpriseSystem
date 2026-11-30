<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Exceptions;

use Modules\Shared\Domain\Exceptions\AppException;

/** Maps to HTTP 423 Locked with Retry-After (AUTH-03). */
final class Locked extends AppException
{
    public function __construct(
        string $errorCode,
        string $message,
        public readonly int $retryAfterSeconds,
        private readonly string $problemTitle = 'This is locked.',
    ) {
        parent::__construct($errorCode, $message);
    }

    public function title(): string
    {
        return $this->problemTitle;
    }

    public function headers(): array
    {
        return ['Retry-After' => (string) max(1, $this->retryAfterSeconds)];
    }
}
