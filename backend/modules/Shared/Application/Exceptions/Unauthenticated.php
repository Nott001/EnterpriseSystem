<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Exceptions;

use Modules\Shared\Domain\Exceptions\AppException;

/** Maps to HTTP 401 with a specific code, e.g. AUTH_INVALID_CREDENTIALS, REAUTH_REQUIRED, SESSION_EXPIRED. */
final class Unauthenticated extends AppException
{
    public function __construct(
        string $errorCode = 'UNAUTHENTICATED',
        string $message = 'Sign in and try again.',
        private readonly string $problemTitle = 'You need to sign in.',
    ) {
        parent::__construct($errorCode, $message);
    }

    public function title(): string
    {
        return $this->problemTitle;
    }
}
