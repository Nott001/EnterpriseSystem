<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

interface ChainStatus
{
    /** The newest audit.verified result, or null when the chain was never verified through the app. */
    public function lastVerification(): ?VerificationSummary;
}
