<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Exceptions;

use Modules\Shared\Domain\Exceptions\AppException;

/** Maps to HTTP 400 Bad Request. */
final class InvalidQueryParameter extends AppException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $errorCode = 'INVALID_QUERY_PARAMETER',
        string $message = 'A query parameter is invalid.',
        array $context = [],
    ) {
        parent::__construct($errorCode, $message, $context);
    }
}
