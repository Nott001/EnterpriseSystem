<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Exceptions;

use Modules\Shared\Domain\Exceptions\AppException;

/** Maps to HTTP 404 Not Found. */
final class NotFound extends AppException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $errorCode = 'NOT_FOUND',
        string $message = 'The requested resource was not found.',
        array $context = [],
    ) {
        parent::__construct($errorCode, $message, $context);
    }
}
