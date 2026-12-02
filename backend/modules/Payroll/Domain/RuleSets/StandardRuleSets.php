<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\RuleSets;

/**
 * The seeded rule sets (spec 10 §2.5, ADR 034 items 3 and 12), as definitions in centavos and ppm. The reference
 * seeder and the shared payroll fixtures both read them. PH_2025 must be confirmed with an accountant before
 * production use.
 */
final class StandardRuleSets
{
    /**
     * code => [name, effective_from, definition].
     *
     * @return array<string, array{name: string, effective_from: string, definition: array<string, mixed>}>
     */
    public static function all(): array
    {
        $legacy = [
            'periods_per_year' => 24,
            'contribution_basis_mode' => 'period',
            'sss' => ['method' => 'percent_cap', 'basis' => 'gross', 'rate_ppm' => 36300, 'cap' => 58130],
            'philhealth' => ['method' => 'percent_clamp', 'basis' => 'gross', 'rate_ppm' => 13750, 'min' => 13750, 'max' => 55000],
            'pagibig' => ['method' => 'flat', 'amount' => 10000],
            'tax' => ['taxable_basis' => 'gross', 'table' => self::train2018()],
        ];
        $ph2025 = [
            'periods_per_year' => 24,
            'contribution_basis_mode' => 'monthly_projected',
            'sss' => ['method' => 'msc_step', 'basis' => 'gross', 'msc_min' => 500000, 'msc_max' => 3500000, 'step' => 50000, 'ee_rate_ppm' => 50000],
            'philhealth' => ['method' => 'premium_share', 'basis' => 'basic', 'rate_ppm' => 50000, 'salary_floor' => 1000000,
                'salary_ceiling' => 10000000, 'employee_share_ppm' => 500000],
            'pagibig' => ['method' => 'tiered_cap', 'basis' => 'gross', 'low_threshold' => 150000, 'low_rate_ppm' => 10000,
                'rate_ppm' => 20000, 'cap' => 20000],
            'tax' => ['taxable_basis' => 'gross_less_contributions', 'table' => self::train2023()],
        ];

        return [
            'LEGACY_2019' => ['name' => 'Legacy app rates (2019)', 'effective_from' => '2019-01-01', 'definition' => $legacy],
            'LEGACY_2019_TABLE' => ['name' => 'Legacy rates with the 2019 SSS table', 'effective_from' => '2019-01-01',
                'definition' => ['sss' => ['method' => 'bracket_table', 'basis' => 'gross', 'rows' => self::sss2019()]] + $legacy],
            'PH_2025' => ['name' => 'Philippines 2025 rates (semi-monthly)', 'effective_from' => '2025-01-01', 'definition' => $ph2025],
            'PH_2025_MONTHLY' => ['name' => 'Philippines 2025 rates (monthly)', 'effective_from' => '2025-01-01',
                'definition' => ['periods_per_year' => 12] + $ph2025],
        ];
    }

    /** @return array<string, mixed> */
    public static function definition(string $code): array
    {
        return self::all()[$code]['definition'] ?? throw new \InvalidArgumentException("Unknown rule set {$code}.");
    }

    /**
     * TRAIN 2018 annual table with the 32 % bracket the legacy app skipped (defect 1).
     *
     * @return list<array{over: int, up_to: int|null, base: int, rate_ppm: int}> */
    private static function train2018(): array
    {
        return self::table([[0, 25_000_000, 0, 0], [25_000_000, 40_000_000, 0, 200000], [40_000_000, 80_000_000, 3_000_000, 250000],
            [80_000_000, 200_000_000, 13_000_000, 300000], [200_000_000, 800_000_000, 49_000_000, 320000], [800_000_000, null, 241_000_000, 350000]]);
    }

    /** @return list<array{over: int, up_to: int|null, base: int, rate_ppm: int}> */
    private static function train2023(): array
    {
        return self::table([[0, 25_000_000, 0, 0], [25_000_000, 40_000_000, 0, 150000], [40_000_000, 80_000_000, 2_250_000, 200000],
            [80_000_000, 200_000_000, 10_250_000, 250000], [200_000_000, 800_000_000, 40_250_000, 300000], [800_000_000, null, 220_250_000, 350000]]);
    }

    /**
     * @param  list<array{int, int|null, int, int}>  $rows
     * @return list<array{over: int, up_to: int|null, base: int, rate_ppm: int}>
     */
    private static function table(array $rows): array
    {
        return array_map(static fn (array $r): array => ['over' => $r[0], 'up_to' => $r[1], 'base' => $r[2], 'rate_ppm' => $r[3]], $rows);
    }

    /**
     * The 2019 SSS employee-share table per cut-off (Appendix A): ₱0–999.99 pays 0, ₱1,000–1,249.99 pays 36.30,
     * then ₱500 bands from ₱1,250 to ₱15,749.99, and ₱15,750 and up pays 581.30.
     *
     * @return list<array{from: int, to: int|null, ee: int}>
     */
    private static function sss2019(): array
    {
        $ee = [5450, 7270, 9080, 10900, 12720, 14530, 16350, 18170, 19980, 21800, 23620, 25430, 27250, 29070, 30880,
            32700, 34520, 36330, 38150, 39970, 41780, 43600, 45420, 47230, 49050, 50870, 52680, 54500, 56320];
        $rows = [['from' => 0, 'to' => 99_999, 'ee' => 0], ['from' => 100_000, 'to' => 124_999, 'ee' => 3630]];
        foreach ($ee as $i => $amount) {
            $from = 125_000 + $i * 50_000;
            $rows[] = ['from' => $from, 'to' => $from + 49_999, 'ee' => $amount];
        }
        $rows[] = ['from' => 1_575_000, 'to' => null, 'ee' => 58130];

        return $rows;
    }
}
