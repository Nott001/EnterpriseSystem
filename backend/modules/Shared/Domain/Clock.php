<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

/** The only source of "now" in Domain and Application code. Always UTC. */
interface Clock
{
    public function now(): \DateTimeImmutable;
}
