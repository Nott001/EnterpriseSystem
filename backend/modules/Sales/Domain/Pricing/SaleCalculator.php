<?php

declare(strict_types=1);

namespace Modules\Sales\Domain\Pricing;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Math;

/**
 * The sale calculation of spec 09 §3, identical to frontend `modules/sales/calc/sale-calculator.js`. Integer
 * centavos and ppm only; R(n, d) is Math::divRoundHalfUp. Totals are always recomputed from the lines. Every rule
 * is checked by the shared fixtures in /shared/fixtures/pos/.
 */
final class SaleCalculator
{
    public const MAX_QTY = 9999;

    public const MAX_LINE_GROSS = 1_000_000_000;

    public const MAX_LINES = 200;

    private const PPM = 1_000_000;

    public static function calculate(Cart $cart): SaleTotals
    {
        if ($cart->lines === []) {
            throw new DomainRuleViolation('CART_EMPTY', 'Add at least one item.');
        }
        if (count($cart->lines) > self::MAX_LINES) {
            throw new DomainRuleViolation('CART_TOO_LARGE', 'A sale can have at most '.self::MAX_LINES.' lines.');
        }

        $lines = [];
        $qty = $gross = $discount = $due = $vatableNet = $exempt = 0;
        foreach ($cart->lines as $i => $line) {
            $priced = self::priceLine($cart, $line, $i);
            $lines[] = $priced;
            $qty += $line->qty;
            $gross = Math::checked($gross + $priced->lineGrossCentavos);
            $discount = Math::checked($discount + $priced->discountCentavos);
            $due = Math::checked($due + $priced->lineNetCentavos);
            if ($priced->vatExempt) {
                $exempt += $priced->lineNetCentavos;
            } else {
                $vatableNet += $priced->lineNetCentavos;
            }
        }

        $vatableSales = $vatAmount = $exemptSales = 0;
        if ($cart->taxMode === Cart::TAX_VAT_INCLUSIVE) {
            $vatableSales = Math::mulDivRoundHalfUp($vatableNet, self::PPM, self::PPM + $cart->vatPpm);
            $vatAmount = $vatableNet - $vatableSales;
            $exemptSales = $exempt;
        }

        return new SaleTotals(
            $lines, $qty, $gross, $discount, $due, $vatableSales, $vatAmount, $exemptSales,
            $cart->payments === null ? null : self::pay($cart->payments, $due),
        );
    }

    /**
     * §3.6: a partial refund of a line is R(line_net × refund_qty, qty); the last remaining units take whatever is
     * left, so the refunds of a line always sum to its net exactly.
     */
    public static function refundAmount(int $lineNetCentavos, int $qty, int $refundedQty, int $refundedAmountCentavos, int $refundQty): int
    {
        if ($refundQty < 1 || $refundQty > self::MAX_QTY) {
            throw new DomainRuleViolation('QTY_OUT_OF_RANGE', 'Refund a quantity from 1 to '.self::MAX_QTY.'.');
        }
        if ($refundedQty + $refundQty > $qty) {
            throw new DomainRuleViolation('REFUND_EXCEEDS_REMAINING', 'Only '.($qty - $refundedQty).' of this line can still be refunded.');
        }
        if ($refundedQty + $refundQty === $qty) {
            return $lineNetCentavos - $refundedAmountCentavos;
        }

        return Math::mulDivRoundHalfUp($lineNetCentavos, $refundQty, $qty);
    }

    private static function priceLine(Cart $cart, CartLine $line, int $i): PricedCartLine
    {
        $context = ['line' => $i];
        if ($line->qty < 1 || $line->qty > self::MAX_QTY) {
            throw new DomainRuleViolation('QTY_OUT_OF_RANGE', 'Enter a quantity from 1 to '.self::MAX_QTY.'.', $context);
        }

        $unit = $line->kind === 'bundle' ? $line->priceCentavos : Math::checked($line->priceCentavos + array_sum($line->modifierDeltasCentavos));
        $lineGross = Math::checked($unit * $line->qty);
        if ($lineGross > self::MAX_LINE_GROSS) {
            throw new DomainRuleViolation('LINE_AMOUNT_OUT_OF_RANGE', 'A line can be at most ₱10,000,000.00.', $context);
        }

        $chosen = $line->discount;
        $kind = $chosen === null ? LineDiscount::NONE : $chosen->kind;
        if ($chosen !== null && $chosen->requiresReference && trim((string) $line->reference) === '') {
            throw new DomainRuleViolation('DISCOUNT_REFERENCE_REQUIRED', "Enter the ID or reference number for {$chosen->code}.", $context);
        }
        if ($kind === LineDiscount::STATUTORY && $cart->taxMode !== Cart::TAX_VAT_INCLUSIVE) {
            throw new DomainRuleViolation('DISCOUNT_NOT_ALLOWED', 'The statutory discount needs VAT-inclusive pricing.', $context);
        }
        if (($kind === LineDiscount::PERCENT_LINE || $kind === LineDiscount::STATUTORY) && ($line->kind === 'bundle' || ! $line->discountEligible)) {
            throw new DomainRuleViolation('DISCOUNT_NOT_ELIGIBLE', 'This item can\'t take that discount.', $context);
        }

        if ($line->kind === 'bundle') {
            $off = Math::checked(Math::mulDivRoundHalfUp($unit, (int) $line->bundleDiscountPpm, self::PPM) * $line->qty);

            return new PricedCartLine($unit, $lineGross, LineDiscount::BUNDLE, $off, $lineGross - $off, false, 0);
        }

        if ($kind === LineDiscount::PERCENT_LINE) {
            $off = Math::mulDivRoundHalfUp($lineGross, (int) $chosen?->ratePpm, self::PPM);

            return new PricedCartLine($unit, $lineGross, $kind, $off, $lineGross - $off, false, 0);
        }

        if ($kind === LineDiscount::STATUTORY) {
            $vatExclusive = Math::mulDivRoundHalfUp($lineGross, self::PPM, self::PPM + $cart->vatPpm);
            $statutory = Math::mulDivRoundHalfUp($vatExclusive, (int) $chosen?->ratePpm, self::PPM);
            $net = $vatExclusive - $statutory;

            return new PricedCartLine($unit, $lineGross, $kind, $lineGross - $net, $net, true, $lineGross - $vatExclusive);
        }

        return new PricedCartLine($unit, $lineGross, LineDiscount::NONE, 0, $lineGross, false, 0);
    }

    /** @param  list<Tender>  $payments */
    private static function pay(array $payments, int $due): PaymentSummary
    {
        $cash = $noncash = 0;
        foreach ($payments as $i => $tender) {
            if (! in_array($tender->method, Tender::METHODS, true) || $tender->amountCentavos < 1) {
                throw new DomainRuleViolation('PAYMENT_INVALID', 'Each payment needs a method and an amount above zero.', ['payment' => $i]);
            }
            if ($tender->method === Tender::CASH) {
                $cash = Math::checked($cash + $tender->amountCentavos);
            } else {
                $noncash = Math::checked($noncash + $tender->amountCentavos);
            }
        }
        if ($noncash > $due) {
            throw new DomainRuleViolation('NONCASH_EXCEEDS_DUE', 'Card and e-wallet payments can\'t be more than the amount due.');
        }
        if ($cash + $noncash < $due) {
            throw new DomainRuleViolation('PAYMENT_INSUFFICIENT', 'The payment is less than the amount due.');
        }

        return new PaymentSummary($cash, $noncash, $cash + $noncash - $due);
    }
}
