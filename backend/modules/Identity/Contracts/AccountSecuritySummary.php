<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/** A user's own security posture for the dashboard's Security widget (spec 06 §2). */
final readonly class AccountSecuritySummary
{
    public function __construct(
        public bool $mfaEnrolled,
        public bool $mfaRequired,
        public ?\DateTimeImmutable $previousLoginAt,
        public ?string $previousLoginIp,
        public int $activeSessions,
    ) {}
}
