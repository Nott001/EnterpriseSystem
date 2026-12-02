<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Modules\Shared\Domain\Math;
use Modules\Shared\Domain\Money;
use Modules\Shared\Domain\Rate;

/**
 * Maps each shared fixture file (`<domain>/<name>`) to the PHP calculation it checks.
 * Mirrors `frontend/tests/fixture-runners.js`. A fixture file without a runner fails the suite.
 */
final class FixtureRunners
{
    /**
     * @return array<string, \Closure(array<string, mixed>): mixed>
     */
    public static function map(): array
    {
        return [
            'money/div-round-half-up' => static fn (array $i): int => Math::divRoundHalfUp($i['num'], $i['den']),
            'money/apply-rate' => static fn (array $i): int => (new Money($i['centavos']))
                ->multiplyQty($i['qty'])
                ->applyRate(new Rate($i['ppm']))
                ->centavos,
            'money/format' => static fn (array $i): string => (new Money($i['centavos']))->format(),
            // Payroll is server-only (01 §7): the JS suite skips these files.
            'payroll/legacy-2019' => self::pay('LEGACY_2019'),
            'payroll/legacy-2019-table' => self::pay('LEGACY_2019_TABLE'),
            'payroll/tax' => self::pay('LEGACY_2019'),
            'payroll/semi-monthly-split' => self::pay('PH_2025'),
            'payroll/monthly' => self::pay('PH_2025_MONTHLY'),
            'payroll/net-negative' => self::pay('LEGACY_2019'),
            'payroll/loans' => static fn (array $i): array => PayrollFixtureRunner::loan($i),
        ];
    }

    /** @return \Closure(array<string, mixed>): mixed */
    private static function pay(string $ruleSet): \Closure
    {
        return static fn (array $i): array => PayrollFixtureRunner::pay($i, $ruleSet);
    }
}
