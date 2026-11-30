<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Exceptions;

/**
 * Base for every expected (non-bug) failure. The stable error code is what clients
 * and the Problem Details renderer rely on; the message is safe to show to users.
 */
abstract class AppException extends \RuntimeException
{
    /**
     * @param  array<string, mixed>  $context  Extra, non-sensitive details for logs and responses.
     */
    public function __construct(
        private readonly string $errorCode,
        string $message,
        private readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    /** A specific problem title; null uses the generic title for the status. */
    public function title(): ?string
    {
        return null;
    }

    /** @return array<string, string> Extra response headers, e.g. Retry-After. */
    public function headers(): array
    {
        return [];
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }
}
