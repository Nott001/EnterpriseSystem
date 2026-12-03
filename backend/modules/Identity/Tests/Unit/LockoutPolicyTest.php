<?php

declare(strict_types=1);

use Modules\Identity\Domain\Lockout\LockoutPolicy;

pest()->group('control:AUTH-04');

// ADR 020: lock after 5 failures within 15 minutes; 15 min × 2^floor((n−1)/5), capped at 24 h.
it('does not lock below five failures in the window', function (): void {
    expect(LockoutPolicy::lockSecondsAfterFailure(4, 4))->toBeNull();
});

it('locks with escalating duration', function (int $window, int $total, int $seconds): void {
    expect(LockoutPolicy::lockSecondsAfterFailure($window, $total))->toBe($seconds);
})->with([
    'first lock' => [5, 5, 900],
    'second lock' => [5, 10, 1800],
    'third lock' => [5, 15, 3600],
    'cap' => [5, 500, 86400],
]);
