<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Modules\Sales\Domain\Pricing\Cart;
use Modules\Sales\Domain\Pricing\CartLine;
use Modules\Sales\Domain\Pricing\LineDiscount;
use Modules\Sales\Domain\Pricing\SaleCalculator;
use Modules\Sales\Domain\Pricing\Tender;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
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
            'pos/sale' => static fn (array $i): array => self::ruleOrResult(fn () => SaleCalculator::calculate(self::cart($i))->toArray()),
            // Seeded random carts with the PHP results (RandomPosCarts); the JS calculator must agree on each.
            'pos/random-carts' => static fn (array $i): array => self::ruleOrResult(fn () => SaleCalculator::calculate(self::cart($i))->toArray()),
            'pos/refund' => static fn (array $i): mixed => self::ruleOrResult(fn () => SaleCalculator::refundAmount(
                $i['line_net_centavos'], $i['qty'], $i['refunded_qty'], $i['refunded_amount_centavos'], $i['refund_qty'],
            )),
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

    /** A broken business rule becomes `{"error": CODE}`, as the fixtures write it. */
    private static function ruleOrResult(\Closure $run): mixed
    {
        try {
            return $run();
        } catch (DomainRuleViolation $e) {
            return ['error' => $e->errorCode()];
        }
    }

    /** @param  array<string, mixed>  $i */
    private static function cart(array $i): Cart
    {
        return new Cart(
            $i['tax_mode'],
            $i['vat_ppm'],
            array_map(fn (array $l) => new CartLine(
                $l['kind'], $l['price_centavos'], $l['modifier_deltas_centavos'], $l['qty'], $l['discount_eligible'], $l['bundle_discount_ppm'],
                $l['discount'] === null ? null : new LineDiscount($l['discount']['code'], $l['discount']['kind'], $l['discount']['rate_ppm'], $l['discount']['requires_reference']),
                $l['reference'] ?? null,
            ), $i['lines']),
            isset($i['payments']) ? array_map(fn (array $p) => new Tender($p['method'], $p['amount_centavos']), $i['payments']) : null,
        );
    }
}
