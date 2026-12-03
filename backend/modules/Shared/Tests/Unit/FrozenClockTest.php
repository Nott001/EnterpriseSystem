<?php

declare(strict_types=1);

use Modules\Shared\Domain\FrozenClock;

pest()->group('control:LOG-06');

it('returns the frozen instant in UTC', function (): void {
    $clock = new FrozenClock(new DateTimeImmutable('2026-11-30 08:00:00', new DateTimeZone('Asia/Manila')));

    expect($clock->now()->format('Y-m-d H:i:s e'))->toBe('2026-11-30 00:00:00 UTC');
});

it('advances by a relative modifier', function (): void {
    $clock = new FrozenClock(new DateTimeImmutable('2026-11-30T00:00:00Z'));
    $clock->advance('+15 minutes');

    expect($clock->now()->format(DATE_ATOM))->toBe('2026-11-30T00:15:00+00:00');
});
