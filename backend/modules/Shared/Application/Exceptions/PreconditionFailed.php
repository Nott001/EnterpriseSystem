<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Exceptions;

use Modules\Shared\Domain\Exceptions\AppException;

/** Maps to HTTP 412 Precondition Failed. */
final class PreconditionFailed extends AppException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $errorCode = 'ETAG_MISMATCH',
        string $message = 'Someone else changed this record. Reload it and try again.',
        array $context = [],
    ) {
        parent::__construct($errorCode, $message, $context);
    }
}
