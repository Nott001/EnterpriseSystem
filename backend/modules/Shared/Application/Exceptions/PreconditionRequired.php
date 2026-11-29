<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Exceptions;

use Modules\Shared\Domain\Exceptions\AppException;

/** Maps to HTTP 428 Precondition Required. */
final class PreconditionRequired extends AppException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $errorCode = 'PRECONDITION_REQUIRED',
        string $message = 'A required request header is missing.',
        array $context = [],
    ) {
        parent::__construct($errorCode, $message, $context);
    }
}
