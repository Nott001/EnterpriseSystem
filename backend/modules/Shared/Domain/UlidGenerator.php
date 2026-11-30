<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

interface UlidGenerator
{
    public function generate(): Ulid;
}
