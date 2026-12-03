<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

/** A clock that only moves when told to; for tests. */
final class FrozenClock implements Clock
{
    private \DateTimeImmutable $at;

    public function __construct(\DateTimeImmutable $at)
    {
        $this->at = $at->setTimezone(new \DateTimeZone('UTC'));
    }

    public function now(): \DateTimeImmutable
    {
        return $this->at;
    }

    public function set(\DateTimeImmutable $at): void
    {
        $this->at = $at;
    }

    public function advance(string $modifier): void
    {
        $this->at = $this->at->modify($modifier);
    }
}
