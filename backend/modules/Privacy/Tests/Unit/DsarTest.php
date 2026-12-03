<?php

declare(strict_types=1);

use Modules\Privacy\Domain\Dsar;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

it('moves received → verified → in_progress → completed', function (): void {
    expect(Dsar::assertTransition('received', 'verified'))->toBeNull()
        ->and(Dsar::assertTransition('verified', 'in_progress'))->toBeNull()
        ->and(Dsar::assertTransition('in_progress', 'completed'))->toBeNull()
        ->and(Dsar::assertTransition('verified', 'completed'))->toBeNull();
});

it('rejects illegal transitions', function (string $from, string $to): void {
    expect(fn () => Dsar::assertTransition($from, $to))->toThrow(DomainRuleViolation::class);
})->with([
    ['received', 'in_progress'],
    ['received', 'completed'],
    ['completed', 'in_progress'],
    ['denied', 'verified'],
    ['in_progress', 'received'],
]);

it('allows denial from any open status', function (string $from): void {
    expect(Dsar::assertTransition($from, 'denied'))->toBeNull();
})->with(['received', 'verified', 'in_progress']);

it('knows which statuses are open and verified', function (): void {
    expect(Dsar::isOpen('received'))->toBeTrue()
        ->and(Dsar::isOpen('completed'))->toBeFalse()
        ->and(Dsar::isVerified('received'))->toBeFalse()
        ->and(Dsar::isVerified('in_progress'))->toBeTrue();
});
