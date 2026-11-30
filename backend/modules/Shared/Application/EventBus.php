<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

use Modules\Shared\Domain\DomainEvent;

interface EventBus
{
    public function publish(DomainEvent ...$events): void;
}
