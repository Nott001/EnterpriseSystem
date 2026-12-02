<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Modules\Payroll\Domain\Engine\InputLine;
use Modules\Payroll\Domain\Engine\PayCalculator;
use Modules\Payroll\Domain\Engine\PayInputs;
use Modules\Payroll\Domain\Engine\PayResult;
use Modules\Payroll\Domain\Engine\PriorCutoff;
use Modules\Payroll\Domain\Engine\PriorCutoffContext;
use Modules\Payroll\Domain\Loans\LoanSchedule;
use Modules\Payroll\Domain\Loans\LoanStatus;
use Modules\Payroll\Domain\Loans\LoanType;
use Modules\Payroll\Domain\RuleSets\RuleSetValidator;
use Modules\Payroll\Domain\RuleSets\StandardRuleSets;

/**
 * Runs the server-only `payroll/*` fixtures (spec 10 §2.6) through the real engine and the seeded rule-set
 * definitions. The fixture's `rule_set` names the definition; `fields` narrows the compared result.
 */
final class PayrollFixtureRunner
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>|list<array<string, mixed>>
     */
    public static function pay(array $input, string $ruleSet): array
    {
        $rules = RuleSetValidator::parse(StandardRuleSets::definition($ruleSet));
        $engine = new PayCalculator;

        if (isset($input['cutoffs'])) {
            /** @var array{0: array<string, mixed>, 1: array<string, mixed>} $cutoffs */
            $cutoffs = $input['cutoffs'];
            $first = $engine->compute(self::inputs($cutoffs[0]), $rules, PriorCutoffContext::firstCutoff());
            $prior = new PriorCutoff($first->grossCentavos, $first->basicCentavos, $first->sssCentavos,
                $first->philhealthCentavos, $first->pagibigCentavos);
            $second = $engine->compute(self::inputs($cutoffs[1]), $rules, PriorCutoffContext::secondCutoff($prior));

            return [self::project($first, $input), self::project($second, $input)];
        }

        return self::project($engine->compute(self::inputs($input), $rules, PriorCutoffContext::firstCutoff()), $input);
    }

    /**
     * Posts `releases` deductions to one loan, as release does.
     *
     * @param  array<string, mixed>  $input
     * @return array{deductions_centavos: list<int>, balance_centavos: int, status: string}
     */
    public static function loan(array $input): array
    {
        $type = LoanType::from(is_string($input['type'] ?? null) ? $input['type'] : 'salary_loan');
        $balance = (int) $input['balance_centavos'];
        $status = LoanStatus::Active;
        $deductions = [];
        for ($i = 0; $i < (int) $input['releases'] && $status === LoanStatus::Active; $i++) {
            $amount = LoanSchedule::defaultDeduction($type, $balance, (int) $input['amortization_centavos']);
            $deductions[] = $amount;
            ['balance_centavos' => $balance, 'status' => $status] = LoanSchedule::post($type, $balance, $status, $amount);
        }

        return ['deductions_centavos' => $deductions, 'balance_centavos' => $balance, 'status' => $status->value];
    }

    /** @param array<string, mixed> $i */
    private static function inputs(array $i): PayInputs
    {
        /** @return list<InputLine> */
        $lines = static fn (string $key): array => array_values(array_map(
            static fn (array $l): InputLine => new InputLine((string) $l['code'], (string) $l['code'], (int) $l['amount_centavos']),
            is_array($i[$key] ?? null) ? $i[$key] : [],
        ));

        return new PayInputs(
            basicRateCentavos: (int) ($i['basic_rate_centavos'] ?? 0),
            basicHoursX100: (int) ($i['basic_hours_x100'] ?? 0),
            honorariumRateCentavos: (int) ($i['honorarium_rate_centavos'] ?? 0),
            honorariumHoursX100: (int) ($i['honorarium_hours_x100'] ?? 0),
            otherRateCentavos: (int) ($i['other_rate_centavos'] ?? 0),
            otherHoursX100: (int) ($i['other_hours_x100'] ?? 0),
            adjustments: $lines('adjustments'),
            loans: $lines('loans'),
            savings: $lines('savings'),
            otherDeductions: $lines('other_deductions'),
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function project(PayResult $result, array $input): array
    {
        $totals = $result->totals();
        if (! isset($input['fields']) || ! is_array($input['fields'])) {
            return $totals;
        }

        return array_intersect_key($totals, array_flip($input['fields']));
    }
}
