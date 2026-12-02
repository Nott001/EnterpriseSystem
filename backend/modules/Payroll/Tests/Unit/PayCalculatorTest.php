<?php

declare(strict_types=1);

use Modules\Payroll\Domain\Engine\InputLine;
use Modules\Payroll\Domain\Engine\PayCalculator;
use Modules\Payroll\Domain\Engine\PayInputs;
use Modules\Payroll\Domain\Engine\PriorCutoff;
use Modules\Payroll\Domain\Engine\PriorCutoffContext;
use Modules\Payroll\Domain\Engine\RuleSet;
use Modules\Payroll\Domain\RuleSets\RuleSetValidator;
use Modules\Payroll\Domain\RuleSets\StandardRuleSets;

function payRules(string $code): RuleSet
{
    return RuleSetValidator::parse(StandardRuleSets::definition($code));
}

function payBasic(int $centavos, array $extra = []): PayInputs
{
    return new PayInputs(...['basicRateCentavos' => $centavos, 'basicHoursX100' => 100] + $extra);
}

it('never lets tax fall as gross rises, from ₱0 to ₱500,000 per cut-off in ₱50 steps', function (string $code): void {
    $rules = payRules($code);
    $engine = new PayCalculator;
    $previous = -1;
    for ($gross = 0; $gross <= 50_000_000; $gross += 5_000) {
        $tax = $engine->compute(payBasic($gross), $rules, PriorCutoffContext::firstCutoff())->taxCentavos;
        expect($tax)->toBeGreaterThanOrEqual($previous, "tax fell at {$gross} centavos");
        $previous = $tax;
    }
})->with(['LEGACY_2019', 'LEGACY_2019_TABLE', 'PH_2025', 'PH_2025_MONTHLY']);

it('itemises earnings with hours and rate, then contributions and tax', function (): void {
    $result = (new PayCalculator)->compute(new PayInputs(50000, 8000, 30000, 1000), payRules('LEGACY_2019'), PriorCutoffContext::firstCutoff());

    expect(array_map(fn ($l) => [$l->kind->value, $l->code, $l->amountCentavos, $l->quantityX100, $l->rateCentavos], $result->lines))->toBe([
        ['earning', 'BASIC', 4000000, 8000, 50000],
        ['earning', 'HONORARIUM', 300000, 1000, 30000],
        ['contribution', 'SSS', 58130, null, null],
        ['contribution', 'PHILHEALTH', 55000, null, null],
        ['contribution', 'PAGIBIG', 10000, null, null],
        ['tax', 'WITHHOLDING_TAX', 831667, null, null],
    ]);
});

it('adds signed adjustments to gross and keeps user-entered lines', function (): void {
    $inputs = payBasic(1_000_000, [
        'adjustments' => [new InputLine('ADJUSTMENT', 'Missed hours', 50_000, referenceEntryUlid: '01JD5Z8Q3N4M6P7R8S9T0V1W2X', note: 'Nov A'),
            new InputLine('ADJUSTMENT', 'Overpayment', -20_000)],
        'loans' => [new InputLine('SALARY_LOAN', 'Salary loan', 30_000, loanUlid: '01JD5Z8Q3N4M6P7R8S9T0V1W2Y')],
        'savings' => [new InputLine('SAVINGS_DEPOSIT', 'Savings', 10_000)],
        'otherDeductions' => [new InputLine('OTHER_1', 'Canteen', 5_000)],
    ]);
    $result = (new PayCalculator)->compute($inputs, payRules('LEGACY_2019'), PriorCutoffContext::firstCutoff());

    expect($result->grossCentavos)->toBe(1_030_000)
        ->and($result->loansCentavos)->toBe(30_000)
        ->and($result->savingsCentavos)->toBe(10_000)
        ->and($result->otherDeductionsCentavos)->toBe(5_000)
        ->and($result->totalDeductionsCentavos)->toBe($result->contributionsTotalCentavos() + 45_000)
        ->and($result->netCentavos)->toBe($result->grossCentavos - $result->totalDeductionsCentavos)
        ->and(array_values(array_filter($result->lines, fn ($l) => ! $l->kind->isComputed())))->toHaveCount(5)
        ->and($result->lines[1]->referenceEntryUlid)->toBe('01JD5Z8Q3N4M6P7R8S9T0V1W2X')
        ->and($result->lines[1]->note)->toBe('Nov A');
});

it('blocks a negative gross without computing contributions on it', function (): void {
    $inputs = payBasic(10_000, ['adjustments' => [new InputLine('ADJUSTMENT', 'Reversal', -50_000)]]);
    $result = (new PayCalculator)->compute($inputs, payRules('LEGACY_2019'), PriorCutoffContext::firstCutoff());

    expect($result->error)->toBe('NET_NEGATIVE')
        ->and($result->sssCentavos + $result->philhealthCentavos + $result->pagibigCentavos + $result->taxCentavos)->toBe(0)
        ->and($result->isBlocked())->toBeTrue();
});

it('projects cut-off 2 as twice itself when cut-off 1 has no entry', function (): void {
    $result = (new PayCalculator)->compute(payBasic(1_500_000), payRules('PH_2025'), PriorCutoffContext::secondCutoff(null));

    expect([$result->sssCentavos, $result->philhealthCentavos, $result->pagibigCentavos])->toBe([75_000, 37_500, 10_000]);
});

it('deducts nothing in cut-off 2 when cut-off 1 already covered the month, and warns', function (): void {
    $prior = new PriorCutoff(3_500_000, 3_500_000, 180_000, 87_500, 10_000); // cut-off 1 took more SSS than the month needs
    $result = (new PayCalculator)->compute(payBasic(0), payRules('PH_2025'), PriorCutoffContext::secondCutoff($prior));

    expect($result->sssCentavos)->toBe(0)
        ->and($result->warnings)->toContain('SSS_TRUE_UP_BELOW_ZERO');
});

it('deducts contributions in full each period under the legacy period mode, whatever the cut-off', function (): void {
    $engine = new PayCalculator;
    $rules = payRules('LEGACY_2019');
    $first = $engine->compute(payBasic(800_000), $rules, PriorCutoffContext::firstCutoff());
    $second = $engine->compute(payBasic(800_000), $rules, PriorCutoffContext::secondCutoff(new PriorCutoff(800_000, 800_000, 29_040, 13_750, 10_000)));

    expect($second->totals())->toBe($first->totals());
});

it('uses basic pay, not gross, as the PhilHealth basis in PH_2025', function (): void {
    $inputs = new PayInputs(basicRateCentavos: 1_500_000, basicHoursX100: 100, otherRateCentavos: 500_000, otherHoursX100: 100);
    $result = (new PayCalculator)->compute($inputs, payRules('PH_2025'), PriorCutoffContext::firstCutoff());

    expect($result->philhealthCentavos)->toBe(37_500) // basic 15,000 → monthly 30,000 → 5 % / 2 / 2
        ->and($result->sssCentavos)->toBe(87_500); // gross 20,000 → monthly 40,000 → MSC 35,000 → 1,750 / 2
});
