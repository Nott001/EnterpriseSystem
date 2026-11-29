<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Exceptions;

use Modules\Shared\Domain\Exceptions\AppException;

/** Maps to HTTP 403 Forbidden. */
final class Forbidden extends AppException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $errorCode = 'FORBIDDEN',
        string $message = "You don't have permission to do this.",
        array $context = [],
    ) {
        parent::__construct($errorCode, $message, $context);
    }
}
