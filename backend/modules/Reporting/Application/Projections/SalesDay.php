<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Projections;

use Modules\Sales\Contracts\SaleView;

/**
 * What a sale, its void and its refunds add to the sales projections (ADR 035 item 3). A sale counts on its
 * completion date; a void reverses that (and adds to the void columns on the same row); a refund counts on the
 * refund date. Payments count net of change.
 */
final class SalesDay
{
    public static function completed(SaleView $sale, string $date): SalesDelta
    {
        $delta = new SalesDelta;
        $t = $sale->totals;
        $delta->add('daily', self::dailyKey($sale, $date), [
            'sale_count' => 1, 'qty' => $t['total_qty'], 'gross_centavos' => $t['gross_total_centavos'], 'discount_centavos' => $t['discount_total_centavos'],
            'net_centavos' => $t['amount_due_centavos'], 'vatable_centavos' => $t['vatable_sales_centavos'], 'vat_centavos' => $t['vat_amount_centavos'],
            'vat_exempt_centavos' => $t['vat_exempt_sales_centavos'],
        ]);
        foreach ($sale->lines as $line) {
            $delta->add('product', self::productKey($sale, $line, $date), [
                'qty' => $line['qty'], 'gross_centavos' => $line['line_gross_centavos'], 'discount_centavos' => $line['discount_centavos'], 'net_centavos' => $line['line_net_centavos'],
            ]);
            if ($line['discount_code'] !== null && $line['discount_centavos'] > 0) {
                $delta->add('discount', ['date' => $date, 'terminal_ulid' => $sale->terminalUlid, 'discount_code' => $line['discount_code']], [
                    'line_count' => 1, 'discount_centavos' => $line['discount_centavos'], 'vat_exempt_centavos' => $line['vat_exempt'] ? $line['line_net_centavos'] : 0,
                ]);
            }
        }
        $change = $t['change_centavos'];
        foreach ($sale->payments as $payment) {
            $amount = $payment['amount_centavos'];
            if ($payment['method'] === 'CASH' && $change > 0) {
                $kept = min($amount, $change);
                $amount -= $kept;
                $change -= $kept;
            }
            $delta->add('payment', ['date' => $date, 'terminal_ulid' => $sale->terminalUlid, 'method' => $payment['method']], ['payment_count' => 1, 'amount_centavos' => $amount]);
        }

        return $delta;
    }

    /**
     * The counters a void adds on the sale's row: subtract completed() from it, then add these.
     *
     * @return array{void_count: int, void_centavos: int}
     */
    public static function voidCounters(SaleView $sale): array
    {
        return ['void_count' => 1, 'void_centavos' => $sale->totals['amount_due_centavos']];
    }

    /**
     * @param  array{id: string, amount_centavos: int, lines: list<array{line_no: int, qty: int, amount_centavos: int}>}  $refund
     */
    public static function refunded(SaleView $sale, array $refund, string $date): SalesDelta
    {
        $delta = new SalesDelta;
        $delta->add('daily', self::dailyKey($sale, $date), ['refund_count' => 1, 'refund_centavos' => $refund['amount_centavos']]);
        $lines = [];
        foreach ($sale->lines as $line) {
            $lines[$line['line_no']] = $line;
        }
        foreach ($refund['lines'] as $refunded) {
            $line = $lines[$refunded['line_no']] ?? null;
            if ($line !== null) {
                $delta->add('product', self::productKey($sale, $line, $date), ['refund_qty' => $refunded['qty'], 'refund_centavos' => $refunded['amount_centavos']]);
            }
        }

        return $delta;
    }

    /** @return array<string, string> */
    private static function dailyKey(SaleView $sale, string $date): array
    {
        return [
            'date' => $date, 'terminal_ulid' => $sale->terminalUlid, 'profile_ulid' => $sale->profileUlid, 'cashier_user_ulid' => $sale->cashierUserUlid,
            'terminal_code' => $sale->terminalCode, 'profile_name' => $sale->profileName, 'cashier_name' => $sale->cashierName,
        ];
    }

    /**
     * @param  array{product_ulid: string, sku: string, name: string, page_name: ?string}  $line
     * @return array<string, ?string>
     */
    private static function productKey(SaleView $sale, array $line, string $date): array
    {
        return [
            'date' => $date, 'terminal_ulid' => $sale->terminalUlid, 'profile_ulid' => $sale->profileUlid, 'product_ulid' => $line['product_ulid'],
            'sku' => $line['sku'], 'name' => $line['name'], 'page_name' => $line['page_name'],
        ];
    }
}
