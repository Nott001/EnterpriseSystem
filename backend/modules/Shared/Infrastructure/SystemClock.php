<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure;

use Modules\Shared\Domain\Clock;

final class SystemClock implements Clock
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
