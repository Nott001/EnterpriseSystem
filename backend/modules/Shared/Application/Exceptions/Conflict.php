<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Exceptions;

use Modules\Shared\Domain\Exceptions\AppException;

/** Maps to HTTP 409 Conflict. */
final class Conflict extends AppException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $errorCode = 'CONFLICT',
        string $message = 'This action conflicts with the current state.',
        array $context = [],
    ) {
        parent::__construct($errorCode, $message, $context);
    }
}
