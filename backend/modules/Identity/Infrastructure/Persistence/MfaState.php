<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Persistence;

final readonly class MfaState
{
    public function __construct(
        public string $secret,
        public ?\DateTimeImmutable $confirmedAt,
        public ?int $lastUsedStep,
    ) {}

    public function isConfirmed(): bool
    {
        return $this->confirmedAt !== null;
    }
}
