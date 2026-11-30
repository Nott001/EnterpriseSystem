<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Persistence;

final readonly class SessionInfo
{
    /** @param string $publicId sha256 of the session ID (ADR 021); the session ID itself never leaves the server. */
    public function __construct(
        public string $publicId,
        public ?string $ip,
        public ?string $userAgent,
        public int $lastActivity,
    ) {}
}
