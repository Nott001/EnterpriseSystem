<?php

declare(strict_types=1);

use Modules\Payroll\Domain\Periods\PeriodGenerator;

it('makes 24 semi-monthly periods with A and B cut-offs', function (): void {
    $periods = PeriodGenerator::forYear(2026, 'SEMI_MONTHLY');

    expect($periods)->toHaveCount(24)
        ->and($periods[0])->toBe(['code' => '2026-01-A', 'start_date' => '2026-01-01', 'end_date' => '2026-01-15', 'pay_date' => '2026-01-15', 'cutoff_index' => 1])
        ->and($periods[3])->toBe(['code' => '2026-02-B', 'start_date' => '2026-02-16', 'end_date' => '2026-02-28', 'pay_date' => '2026-02-27', 'cutoff_index' => 2])
        ->and(PeriodGenerator::forYear(2028, 'SEMI_MONTHLY')[3]['end_date'])->toBe('2028-02-29');
});

it('moves a weekend pay date to the Friday before, unless told to keep it', function (): void {
    // 2026-11-15 is a Sunday; 2026-11-30 a Monday; 2026-08-15 a Saturday.
    $periods = array_column(PeriodGenerator::forYear(2026, 'SEMI_MONTHLY'), 'pay_date', 'code');
    $kept = array_column(PeriodGenerator::forYear(2026, 'SEMI_MONTHLY', false), 'pay_date', 'code');

    expect($periods['2026-11-A'])->toBe('2026-11-13')
        ->and($periods['2026-08-A'])->toBe('2026-08-14')
        ->and($periods['2026-11-B'])->toBe('2026-11-30')
        ->and($kept['2026-11-A'])->toBe('2026-11-15');
});

it('makes 12 monthly periods coded by month, cut-off 1 (ADR 034 item 3)', function (): void {
    $periods = PeriodGenerator::forYear(2026, 'MONTHLY');

    expect($periods)->toHaveCount(12)
        ->and($periods[10])->toBe(['code' => '2026-11', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'pay_date' => '2026-11-30', 'cutoff_index' => 1])
        ->and($periods[4]['pay_date'])->toBe('2026-05-29'); // 2026-05-31 is a Sunday
});
