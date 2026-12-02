<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\RuleSets;

use Modules\Payroll\Domain\Engine\Basis;
use Modules\Payroll\Domain\Engine\BasisMode;
use Modules\Payroll\Domain\Engine\Contribution;
use Modules\Payroll\Domain\Engine\Contributions\BracketRow;
use Modules\Payroll\Domain\Engine\Contributions\BracketTable;
use Modules\Payroll\Domain\Engine\Contributions\Flat;
use Modules\Payroll\Domain\Engine\Contributions\MscStep;
use Modules\Payroll\Domain\Engine\Contributions\PercentCap;
use Modules\Payroll\Domain\Engine\Contributions\PercentClamp;
use Modules\Payroll\Domain\Engine\Contributions\PremiumShare;
use Modules\Payroll\Domain\Engine\Contributions\TieredCap;
use Modules\Payroll\Domain\Engine\RuleSet;
use Modules\Payroll\Domain\Engine\TaxableBasis;
use Modules\Payroll\Domain\Engine\TaxBracket;
use Modules\Payroll\Domain\Engine\TaxTable;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Math;

/**
 * Parses and validates a rule-set definition (spec 10 §2.2). Shape and range problems fail with
 * VALIDATION_FAILED and per-field messages. Bracket problems fail with RULESET_INVALID_BRACKETS (order, first
 * and last bracket) or RULESET_NON_MONOTONIC (a gap, an overlap, or a base that doesn't chain), so a table that
 * skips the 32 % band, as the legacy app did, can never be saved.
 */
final class RuleSetValidator
{
    public const MAX_CENTAVOS = 100_000_000_000; // ₱1,000,000,000: keeps basis × ppm far from int overflow

    public const MAX_PPM = 1_000_000;

    private const TOP_KEYS = ['periods_per_year', 'contribution_basis_mode', 'sss', 'philhealth', 'pagibig', 'tax'];

    /** Methods allowed per contribution and the number fields each needs (spec 10 §2.2 table). */
    private const METHODS = [
        'sss' => [
            'percent_cap' => ['rate_ppm' => 'ppm', 'cap' => 'centavos'],
            'bracket_table' => [],
            'msc_step' => ['msc_min' => 'centavos', 'msc_max' => 'centavos', 'step' => 'centavos', 'ee_rate_ppm' => 'ppm'],
        ],
        'philhealth' => [
            'percent_clamp' => ['rate_ppm' => 'ppm', 'min' => 'centavos', 'max' => 'centavos'],
            'premium_share' => ['rate_ppm' => 'ppm', 'salary_floor' => 'centavos', 'salary_ceiling' => 'centavos', 'employee_share_ppm' => 'ppm'],
        ],
        'pagibig' => [
            'flat' => ['amount' => 'centavos'],
            'tiered_cap' => ['low_threshold' => 'centavos', 'low_rate_ppm' => 'ppm', 'rate_ppm' => 'ppm', 'cap' => 'centavos'],
        ],
    ];

    /** @var array<string, list<string>> */
    private array $errors = [];

    /** @param array<mixed> $definition */
    public static function parse(array $definition): RuleSet
    {
        return (new self)->build($definition);
    }

    /** @param array<mixed> $definition */
    private function build(array $definition): RuleSet
    {
        $this->unknownKeys($definition, self::TOP_KEYS, '');

        $periods = $definition['periods_per_year'] ?? null;
        if (! in_array($periods, [12, 24], true)) {
            $this->fail('periods_per_year', 'Periods per year must be 12 (monthly) or 24 (semi-monthly).');
        }
        $mode = is_string($definition['contribution_basis_mode'] ?? null) ? BasisMode::tryFrom($definition['contribution_basis_mode']) : null;
        if ($mode === null) {
            $this->fail('contribution_basis_mode', 'The contribution basis mode must be "period" or "monthly_projected".');
        }

        $sss = $this->contribution('sss', $definition['sss'] ?? null);
        $philhealth = $this->contribution('philhealth', $definition['philhealth'] ?? null);
        $pagibig = $this->contribution('pagibig', $definition['pagibig'] ?? null);
        $this->throwIfErrors();

        $tax = $this->taxTable($definition['tax'] ?? null);

        /** @var int $periods */
        /** @var BasisMode $mode */
        /** @var Contribution $sss */
        /** @var Contribution $philhealth */
        /** @var Contribution $pagibig */
        return new RuleSet($periods, $mode, $sss, $philhealth, $pagibig, $tax);
    }

    private function contribution(string $name, mixed $spec): ?Contribution
    {
        if (! is_array($spec)) {
            $this->fail($name, 'This contribution is required.');

            return null;
        }
        $method = $spec['method'] ?? null;
        $fields = is_string($method) ? (self::METHODS[$name][$method] ?? null) : null;
        if ($fields === null) {
            $this->fail($name.'.method', 'Choose one of: '.implode(', ', array_keys(self::METHODS[$name])).'.');

            return null;
        }

        $optional = match ($method) {
            'percent_cap' => ['zero_below'],
            'flat' => ['basis'],
            default => [],
        };
        $extra = $method === 'bracket_table' ? ['rows'] : [];
        $required = $method === 'flat' ? array_keys($fields) : ['basis', ...array_keys($fields)];
        $this->unknownKeys($spec, ['method', ...$required, ...$optional, ...$extra], $name.'.');

        $basis = Basis::tryFrom(is_string($spec['basis'] ?? null) ? $spec['basis'] : ($method === 'flat' ? 'gross' : ''));
        if ($basis === null) {
            $this->fail($name.'.basis', 'The basis must be "gross" or "basic".');
        }
        $v = [];
        foreach ($fields as $field => $kind) {
            $v[$field] = $this->number($spec, $field, $kind, $name.'.');
        }
        $zeroBelow = array_key_exists('zero_below', $spec) ? $this->number($spec, 'zero_below', 'centavos', $name.'.') : null;
        $rows = $method === 'bracket_table' ? $this->bracketRows($spec['rows'] ?? null, $name.'.rows') : [];

        if ($basis === null || in_array(null, $v, true) || ($zeroBelow === null && array_key_exists('zero_below', $spec))) {
            return null;
        }
        /** @var array<string, int> $v */

        return match ($method) {
            'percent_cap' => new PercentCap($basis, $v['rate_ppm'], $v['cap'], $zeroBelow),
            'bracket_table' => new BracketTable($basis, $rows),
            'msc_step' => $this->mscStep($name, $basis, $v),
            'percent_clamp' => $this->ordered($name, 'max', $v['min'], $v['max'])
                ? new PercentClamp($basis, $v['rate_ppm'], $v['min'], $v['max']) : null,
            'premium_share' => $this->ordered($name, 'salary_ceiling', $v['salary_floor'], $v['salary_ceiling'])
                ? new PremiumShare($basis, $v['rate_ppm'], $v['salary_floor'], $v['salary_ceiling'], $v['employee_share_ppm']) : null,
            'flat' => new Flat($v['amount'], $basis),
            default => new TieredCap($basis, $v['low_threshold'], $v['low_rate_ppm'], $v['rate_ppm'], $v['cap']),
        };
    }

    /** @param array<string, int> $v */
    private function mscStep(string $name, Basis $basis, array $v): ?MscStep
    {
        if ($v['step'] === 0 || $v['msc_max'] < $v['msc_min'] || ($v['msc_max'] - $v['msc_min']) % $v['step'] !== 0) {
            $this->fail($name.'.step', 'The step must be above 0 and divide the range from the minimum to the maximum salary credit.');

            return null;
        }

        return new MscStep($basis, $v['msc_min'], $v['msc_max'], $v['step'], $v['ee_rate_ppm']);
    }

    private function ordered(string $name, string $field, int $low, int $high): bool
    {
        if ($high < $low) {
            $this->fail($name.'.'.$field, 'The upper limit must not be below the lower limit.');

            return false;
        }

        return true;
    }

    /** @return list<BracketRow> */
    private function bracketRows(mixed $rows, string $path): array
    {
        if (! is_array($rows) || ! array_is_list($rows) || $rows === [] || count($rows) > 200) {
            $this->fail($path, 'Add between 1 and 200 rows.');

            return [];
        }
        $parsed = [];
        $next = 0;
        foreach ($rows as $i => $row) {
            $at = $path.'.'.$i.'.';
            if (! is_array($row)) {
                $this->fail(rtrim($at, '.'), 'Each row needs from, to and ee.');

                return [];
            }
            $this->unknownKeys($row, ['from', 'to', 'ee'], $at);
            $from = $this->number($row, 'from', 'centavos', $at);
            $ee = $this->number($row, 'ee', 'centavos', $at);
            $last = $i === count($rows) - 1;
            $to = ($row['to'] ?? null) === null && $last ? null : $this->number($row, 'to', 'centavos', $at);
            if ($from === null || $ee === null || ($to === null && ! $last)) {
                return [];
            }
            if ($from !== $next || ($to !== null && $to < $from) || ($last && $to !== null)) {
                $this->fail(rtrim($at, '.'), 'Rows must start at 0, follow each other without gaps, and the last row must be open-ended.');

                return [];
            }
            $parsed[] = new BracketRow($from, $to, $ee);
            $next = $to === null ? 0 : $to + 1;
        }

        return $parsed;
    }

    private function taxTable(mixed $tax): TaxTable
    {
        if (! is_array($tax)) {
            $this->fail('tax', 'The tax table is required.');
            $this->throwIfErrors();
        }
        /** @var array<mixed> $tax */
        $this->unknownKeys($tax, ['taxable_basis', 'table'], 'tax.');
        $basis = is_string($tax['taxable_basis'] ?? null) ? TaxableBasis::tryFrom($tax['taxable_basis']) : null;
        if ($basis === null) {
            $this->fail('tax.taxable_basis', 'The taxable basis must be "gross" or "gross_less_contributions".');
        }
        $table = $tax['table'] ?? null;
        if (! is_array($table) || ! array_is_list($table) || $table === [] || count($table) > 50) {
            $this->fail('tax.table', 'Add between 1 and 50 brackets.');
        }
        $this->throwIfErrors();
        /** @var list<mixed> $table */
        $brackets = [];
        foreach ($table as $i => $row) {
            $at = 'tax.table.'.$i.'.';
            if (! is_array($row)) {
                $this->fail('tax.table.'.$i, 'Each bracket needs over, up_to, base and rate_ppm.');

                continue;
            }
            $this->unknownKeys($row, ['over', 'up_to', 'base', 'rate_ppm'], $at);
            $over = $this->number($row, 'over', 'centavos', $at);
            $upTo = ($row['up_to'] ?? null) === null ? null : $this->number($row, 'up_to', 'centavos', $at);
            $base = $this->number($row, 'base', 'centavos', $at);
            $rate = $this->number($row, 'rate_ppm', 'ppm', $at);
            if ($over !== null && $base !== null && $rate !== null) {
                $brackets[] = new TaxBracket($over, $upTo, $base, $rate);
            }
        }
        $this->throwIfErrors();
        /** @var TaxableBasis $basis */
        $this->checkBrackets($brackets);

        return new TaxTable($basis, $brackets);
    }

    /** @param list<TaxBracket> $brackets */
    private function checkBrackets(array $brackets): void
    {
        $last = count($brackets) - 1;
        foreach ($brackets as $i => $b) {
            $structural = match (true) {
                $i === 0 && $b->overCentavos !== 0 => 'The first bracket must start at 0.',
                $i === 0 && $b->baseCentavos !== 0 => 'The first bracket\'s base must be 0.',
                $i === $last && $b->upToCentavos !== null => 'The last bracket must be open-ended (no upper limit).',
                $i !== $last && $b->upToCentavos === null => 'Only the last bracket may be open-ended.',
                $b->upToCentavos !== null && $b->upToCentavos <= $b->overCentavos => 'Each bracket\'s upper limit must be above its lower limit.',
                $i > 0 && $b->overCentavos <= $brackets[$i - 1]->overCentavos => 'Brackets must be in ascending order.',
                default => null,
            };
            if ($structural !== null) {
                throw new DomainRuleViolation('RULESET_INVALID_BRACKETS', $structural, ['errors' => ['tax.table.'.$i => [$structural]]]);
            }
        }

        for ($i = 1; $i <= $last; $i++) {
            $prev = $brackets[$i - 1];
            $b = $brackets[$i];
            if ($b->overCentavos !== $prev->upToCentavos) {
                $message = 'This bracket must start where the previous one ends; a skipped band lets tax drop as income rises.';
                throw new DomainRuleViolation('RULESET_NON_MONOTONIC', $message, ['errors' => ['tax.table.'.$i.'.over' => [$message]]]);
            }
            /** @var int $prevUpTo */
            $prevUpTo = $prev->upToCentavos;
            $expected = $prev->baseCentavos + Math::mulDivRoundHalfUp($prevUpTo - $prev->overCentavos, $prev->ratePpm, 1_000_000);
            if ($b->baseCentavos !== $expected) {
                $message = sprintf('The base must equal the tax at the previous bracket\'s upper limit (%d centavos).', $expected);
                throw new DomainRuleViolation('RULESET_NON_MONOTONIC', $message, ['errors' => ['tax.table.'.$i.'.base' => [$message]]]);
            }
        }
    }

    /** @param array<mixed> $spec */
    private function number(array $spec, string $field, string $kind, string $prefix): ?int
    {
        $value = $spec[$field] ?? null;
        $max = $kind === 'ppm' ? self::MAX_PPM : self::MAX_CENTAVOS;
        if (! is_int($value) || $value < 0 || $value > $max) {
            $this->fail($prefix.$field, $kind === 'ppm'
                ? 'Enter a rate between 0 and 1,000,000 ppm (0–100 %).'
                : 'Enter a whole number of centavos between 0 and 100,000,000,000.');

            return null;
        }

        return $value;
    }

    /**
     * @param  array<mixed>  $spec
     * @param  list<string>  $allowed
     */
    private function unknownKeys(array $spec, array $allowed, string $prefix): void
    {
        foreach (array_keys($spec) as $key) {
            if (! in_array($key, $allowed, true)) {
                $this->fail($prefix.$key, 'This field is not allowed.');
            }
        }
    }

    private function fail(string $path, string $message): void
    {
        $this->errors[$path] ??= [];
        $this->errors[$path][] = $message;
    }

    private function throwIfErrors(): void
    {
        if ($this->errors !== []) {
            $count = count($this->errors);
            throw new DomainRuleViolation('VALIDATION_FAILED',
                $count === 1 ? '1 rule-set field needs attention.' : "{$count} rule-set fields need attention.",
                ['errors' => $this->errors]);
        }
    }
}
