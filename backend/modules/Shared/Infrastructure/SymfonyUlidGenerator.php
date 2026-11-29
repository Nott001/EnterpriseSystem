<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure;

use Modules\Shared\Domain\Ulid;
use Modules\Shared\Domain\UlidGenerator;
use Symfony\Component\Uid\Ulid as SymfonyUlid;

final class SymfonyUlidGenerator implements UlidGenerator
{
    public function generate(): Ulid
    {
        return new Ulid((string) new SymfonyUlid);
    }
}
