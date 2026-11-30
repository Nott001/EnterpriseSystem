<?php

declare(strict_types=1);

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Rate;

it('accepts the full 0 to 100% range', function (int $ppm): void {
    expect((new Rate($ppm))->ppm)->toBe($ppm);
})->with([0, 1, 300000, 1_000_000]);

it('rejects rates outside 0 to 100%', function (int $ppm): void {
    try {
        new Rate($ppm);
        $this->fail('Expected DomainRuleViolation');
    } catch (DomainRuleViolation $e) {
        expect($e->errorCode())->toBe('RATE_OUT_OF_RANGE');
    }
})->with(['above 100%' => 1_000_001, 'negative' => -1]);

it('allows rates above 100% when explicitly allowed', function (): void {
    expect((new Rate(1_000_001, allowAboveOne: true))->ppm)->toBe(1_000_001);
});

it('still rejects negative rates when above-one is allowed', function (): void {
    new Rate(-1, allowAboveOne: true);
})->throws(DomainRuleViolation::class);

it('formats as a percentage with trailing zeros trimmed', function (int $ppm, string $expected): void {
    expect((new Rate($ppm))->format())->toBe($expected);
})->with([
    [300000, '30%'],
    [13750, '1.375%'],
    [36300, '3.63%'],
    [0, '0%'],
    [1, '0.0001%'],
    [1_000_000, '100%'],
    [125000, '12.5%'],
]);
