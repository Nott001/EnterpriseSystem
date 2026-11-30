<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Ulid;
use Modules\Shared\Infrastructure\LaravelEventBus;

final readonly class SharedTestThingHappened extends DomainEvent
{
    public function name(): string
    {
        return 'shared_test.thing_happened';
    }
}

function sharedTestEvent(string $ulid): SharedTestThingHappened
{
    return new SharedTestThingHappened(new Ulid($ulid), new DateTimeImmutable('2026-11-30T00:00:00Z'));
}

it('binds the EventBus to the Laravel adapter as a singleton', function (): void {
    expect(app(EventBus::class))->toBeInstanceOf(LaravelEventBus::class)
        ->and(app(EventBus::class))->toBe(app(EventBus::class));
});

it('dispatches each published event to its listeners in order', function (): void {
    $received = [];
    Event::listen(SharedTestThingHappened::class, function (SharedTestThingHappened $e) use (&$received): void {
        $received[] = (string) $e->eventId;
    });

    app(EventBus::class)->publish(
        sharedTestEvent('01JD5Z8Q3N4M6P7R8S9T0V1W2X'),
        sharedTestEvent('01JD5Z8Q3N4M6P7R8S9T0V1W2Y'),
    );

    expect($received)->toBe(['01JD5Z8Q3N4M6P7R8S9T0V1W2X', '01JD5Z8Q3N4M6P7R8S9T0V1W2Y']);
});

it('does nothing when publishing no events', function (): void {
    Event::fake();

    app(EventBus::class)->publish();

    Event::assertNothingDispatched();
});
