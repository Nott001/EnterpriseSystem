<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure;

use Illuminate\Contracts\Events\Dispatcher;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Domain\DomainEvent;

/** Publishes domain events through Laravel's dispatcher; listeners subscribe by event class. */
final readonly class LaravelEventBus implements EventBus
{
    public function __construct(private Dispatcher $events) {}

    public function publish(DomainEvent ...$events): void
    {
        foreach ($events as $event) {
            $this->events->dispatch($event);
        }
    }
}
