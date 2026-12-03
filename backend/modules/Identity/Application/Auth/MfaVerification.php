<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

/** The MFA step's outcome, plus the trusted-device token when the user asked to remember this browser. */
final readonly class MfaVerification
{
    public function __construct(
        public LoginStatus $status,
        #[\SensitiveParameter] public ?string $deviceToken = null,
    ) {}
}
