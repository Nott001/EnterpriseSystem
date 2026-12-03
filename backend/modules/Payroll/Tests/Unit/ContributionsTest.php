<?php

declare(strict_types=1);

use Modules\Payroll\Domain\Engine\Basis;
use Modules\Payroll\Domain\Engine\Contributions\MscStep;
use Modules\Payroll\Domain\Engine\Contributions\PercentCap;
use Modules\Payroll\Domain\Engine\Contributions\PercentClamp;
use Modules\Payroll\Domain\Engine\Contributions\PremiumShare;
use Modules\Payroll\Domain\Engine\Contributions\TieredCap;
use Modules\Payroll\Domain\RuleSets\RuleSetValidator;
use Modules\Payroll\Domain\RuleSets\StandardRuleSets;

it('rounds the SSS salary credit to the nearest step between the limits', function (int $basis, int $msc): void {
    $sss = new MscStep(Basis::Gross, 500_000, 3_500_000, 50_000, 50_000);

    expect($sss->salaryCredit($basis))->toBe($msc)
        ->and($sss->amount($basis))->toBe(intdiv($msc, 20));
})->with([
    'zero' => [0, 500_000],
    'just under the first half step' => [524_999, 500_000],
    'the first half step' => [525_000, 550_000],
    'mid range' => [2_024_999, 2_000_000],
    'mid range half step' => [2_025_000, 2_050_000],
    'just under the top half step' => [3_474_999, 3_450_000],
    'the top half step' => [3_475_000, 3_500_000],
    'above the maximum' => [9_000_000, 3_500_000],
]);

it('caps a percentage and zeroes amounts below an optional threshold', function (): void {
    $sss = new PercentCap(Basis::Gross, 36_300, 58_130, zeroBelowCentavos: 100_000);

    expect($sss->amount(99_999))->toBe(0)
        ->and($sss->amount(100_000))->toBe(3_630)
        ->and($sss->amount(10_000_000))->toBe(58_130);
});

it('clamps PhilHealth between its minimum and maximum', function (): void {
    $ph = new PercentClamp(Basis::Gross, 13_750, 13_750, 55_000);

    expect($ph->amount(0))->toBe(13_750)
        ->and($ph->amount(1_000_000))->toBe(13_750)
        ->and($ph->amount(2_000_000))->toBe(27_500)
        ->and($ph->amount(9_000_000))->toBe(55_000);
});

it('charges the employee only their share of the PhilHealth premium', function (): void {
    $ph = new PremiumShare(Basis::Basic, 50_000, 1_000_000, 10_000_000, 500_000);

    expect($ph->amount(0))->toBe(25_000)
        ->and($ph->amount(3_000_000))->toBe(75_000)
        ->and($ph->amount(50_000_000))->toBe(250_000);
});

it('uses the low Pag-IBIG rate up to the threshold, then caps', function (): void {
    $pi = new TieredCap(Basis::Gross, 150_000, 10_000, 20_000, 20_000);

    expect($pi->amount(150_000))->toBe(1_500)
        ->and($pi->amount(150_001))->toBe(3_000)
        ->and($pi->amount(5_000_000))->toBe(20_000);
});

it('looks up the 2019 SSS table at its edges', function (int $gross, int $ee): void {
    $rules = RuleSetValidator::parse(StandardRuleSets::definition('LEGACY_2019_TABLE'));

    expect($rules->sss->amount($gross))->toBe($ee);
})->with([
    [0, 0], [99_999, 0], [100_000, 3_630], [124_999, 3_630], [125_000, 5_450], [824_999, 29_070],
    [825_000, 30_880], [1_574_999, 56_320], [1_575_000, 58_130], [99_000_000, 58_130],
]);
