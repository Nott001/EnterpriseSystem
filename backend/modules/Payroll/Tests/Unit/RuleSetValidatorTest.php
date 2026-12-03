<?php

declare(strict_types=1);

use Modules\Payroll\Domain\RuleSets\RuleSetValidator;
use Modules\Payroll\Domain\RuleSets\StandardRuleSets;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** @return array<string, mixed> */
function legacyDefinition(): array
{
    return StandardRuleSets::definition('LEGACY_2019');
}

function ruleSetError(array $definition): DomainRuleViolation
{
    try {
        RuleSetValidator::parse($definition);
    } catch (DomainRuleViolation $e) {
        return $e;
    }
    throw new RuntimeException('The definition was accepted.');
}

it('accepts every seeded rule set', function (string $code): void {
    expect(RuleSetValidator::parse(StandardRuleSets::definition($code))->periodsPerYear)->toBeIn([12, 24]);
})->with(['LEGACY_2019', 'LEGACY_2019_TABLE', 'PH_2025', 'PH_2025_MONTHLY']);

it('rejects a table that skips the 32 % band, as the legacy app did', function (): void {
    $definition = legacyDefinition();
    unset($definition['tax']['table'][4]); // 2,000,000–8,000,000 at 32 %
    $definition['tax']['table'] = array_values($definition['tax']['table']);

    $e = ruleSetError($definition);

    expect($e->errorCode())->toBe('RULESET_NON_MONOTONIC')
        ->and($e->context()['errors'])->toHaveKey('tax.table.4.over');
});

it('rejects a table that stretches a band over the skipped one, because the bases no longer chain', function (): void {
    $definition = legacyDefinition();
    $definition['tax']['table'][3]['up_to'] = 800_000_000;
    unset($definition['tax']['table'][4]);
    $definition['tax']['table'] = array_values($definition['tax']['table']);

    expect(ruleSetError($definition)->errorCode())->toBe('RULESET_NON_MONOTONIC');
});

it('rejects a base that does not equal the tax at the previous upper limit', function (): void {
    $definition = legacyDefinition();
    $definition['tax']['table'][2]['base'] = 2_999_999;

    $e = ruleSetError($definition);

    expect($e->errorCode())->toBe('RULESET_NON_MONOTONIC')
        ->and($e->context()['errors'])->toHaveKey('tax.table.2.base');
});

it('rejects badly ordered or bounded brackets', function (callable $change): void {
    $definition = legacyDefinition();
    $change($definition);

    expect(ruleSetError($definition)->errorCode())->toBe('RULESET_INVALID_BRACKETS');
})->with([
    'first bracket not at 0' => [function (array &$d): void {
        $d['tax']['table'][0]['over'] = 1;
    }],
    'last bracket closed' => [function (array &$d): void {
        $d['tax']['table'][5]['up_to'] = 900_000_000;
    }],
    'middle bracket open' => [function (array &$d): void {
        $d['tax']['table'][2]['up_to'] = null;
    }],
    'upper limit not above lower' => [function (array &$d): void {
        $d['tax']['table'][1]['up_to'] = 25_000_000;
    }],
]);

it('rejects bad shapes with field errors', function (callable $change, string $field): void {
    $definition = legacyDefinition();
    $change($definition);

    $e = ruleSetError($definition);

    expect($e->errorCode())->toBe('VALIDATION_FAILED')
        ->and($e->context()['errors'])->toHaveKey($field);
})->with([
    'unknown top-level field' => [function (array &$d): void {
        $d['bonus'] = 1;
    }, 'bonus'],
    'periods per year' => [function (array &$d): void {
        $d['periods_per_year'] = 26;
    }, 'periods_per_year'],
    'basis mode' => [function (array &$d): void {
        $d['contribution_basis_mode'] = 'weekly';
    }, 'contribution_basis_mode'],
    'method from another contribution' => [function (array &$d): void {
        $d['sss']['method'] = 'flat';
    }, 'sss.method'],
    'rate above 100 %' => [function (array &$d): void {
        $d['sss']['rate_ppm'] = 1_000_001;
    }, 'sss.rate_ppm'],
    'negative cap' => [function (array &$d): void {
        $d['sss']['cap'] = -1;
    }, 'sss.cap'],
    'float rate' => [function (array &$d): void {
        $d['philhealth']['rate_ppm'] = 13750.5;
    }, 'philhealth.rate_ppm'],
    'unknown basis' => [function (array &$d): void {
        $d['philhealth']['basis'] = 'net';
    }, 'philhealth.basis'],
    'clamp upside down' => [function (array &$d): void {
        $d['philhealth']['min'] = 60_000;
    }, 'philhealth.max'],
    'missing tax' => [function (array &$d): void {
        unset($d['tax']);
    }, 'tax'],
    'tax basis' => [function (array &$d): void {
        $d['tax']['taxable_basis'] = 'net';
    }, 'tax.taxable_basis'],
    'unknown bracket field' => [function (array &$d): void {
        $d['tax']['table'][0]['note'] = 'x';
    }, 'tax.table.0.note'],
]);

it('rejects an SSS table with a gap and a salary-credit step that does not divide the range', function (): void {
    $table = StandardRuleSets::definition('LEGACY_2019_TABLE');
    $table['sss']['rows'][3]['from'] += 1;
    expect(ruleSetError($table)->context()['errors'])->toHaveKey('sss.rows.3');

    $ph = StandardRuleSets::definition('PH_2025');
    $ph['sss']['step'] = 70_000;
    expect(ruleSetError($ph)->context()['errors'])->toHaveKey('sss.step');
});
