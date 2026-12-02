<?php

declare(strict_types=1);

use Modules\Reporting\Domain\DateRange;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

// Spec 11 §3 presets (ADR 035 item 21).

it('resolves the presets against today', function (string $preset, string $today, string $from, string $to): void {
    $range = DateRange::resolve($preset, null, null, $today);
    expect([$range->from, $range->to])->toBe([$from, $to]);
})->with([
    ['today', '2026-11-20', '2026-11-20', '2026-11-20'],
    ['this_cutoff', '2026-11-15', '2026-11-01', '2026-11-15'],
    ['this_cutoff', '2026-11-16', '2026-11-16', '2026-11-30'],
    ['this_cutoff', '2027-02-20', '2027-02-16', '2027-02-28'],
    ['this_month', '2026-11-20', '2026-11-01', '2026-11-30'],
    ['last_month', '2026-03-31', '2026-02-01', '2026-02-28'],
    ['last_month', '2026-01-10', '2025-12-01', '2025-12-31'],
]);

it('takes a custom range of up to 366 days and defaults to this month', function (): void {
    expect(DateRange::resolve(null, '2026-01-01', '2027-01-01', '2026-11-20')->days())->toBe(366)
        ->and(DateRange::resolve(null, null, null, '2026-11-20')->preset)->toBe('this_month');
});

it('refuses a bad range', function (?string $preset, ?string $from, ?string $to): void {
    expect(fn () => DateRange::resolve($preset, $from, $to, '2026-11-20'))->toThrow(DomainRuleViolation::class);
})->with([
    ['yesterday', null, null],
    ['custom', '2026-11-01', null],
    ['custom', '2026-11-10', '2026-11-01'],
    ['custom', '2026-02-30', '2026-03-01'],
    ['custom', '2026-01-01', '2027-01-02'],
]);
