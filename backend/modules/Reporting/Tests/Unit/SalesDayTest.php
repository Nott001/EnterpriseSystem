<?php

declare(strict_types=1);

use Modules\Reporting\Application\Projections\SalesDay;
use Modules\Reporting\Domain\BusinessDate;
use Modules\Sales\Contracts\SaleView;

// ADR 035 items 2 and 3: what one sale, its void and its refunds add to the sales projections.

function reportSale(): SaleView
{
    // Burger ₱112 with the statutory discount (VAT-exempt, ₱80 net) + Fries ₱50 at 30 % (₱35 net) = ₱115; cash ₱200, change ₱85.
    return new SaleView('S1', 'T01-00000001', 'T1', 'T01', 'SH1', 'U1', 'Cash One', 'P1', 'Food', 1, 'vat_inclusive', 120_000, 'completed',
        '2026-11-02T16:30:00.000Z', null,
        ['total_qty' => 2, 'gross_total_centavos' => 16_200, 'discount_total_centavos' => 4_700, 'amount_due_centavos' => 11_500,
            'vatable_sales_centavos' => 3_125, 'vat_amount_centavos' => 375, 'vat_exempt_sales_centavos' => 8_000, 'paid_total_centavos' => 20_000, 'change_centavos' => 8_500],
        [
            ['line_no' => 1, 'product_ulid' => 'PB', 'sku' => 'BURGER', 'name' => 'Burger', 'page_name' => 'Meals', 'qty' => 1, 'refunded_qty' => 0, 'unit_price_centavos' => 11_200,
                'line_gross_centavos' => 11_200, 'discount_code' => 'T_SCPWD', 'discount_kind' => 'statutory_senior_pwd', 'discount_centavos' => 3_200, 'line_net_centavos' => 8_000, 'vat_exempt' => true],
            ['line_no' => 2, 'product_ulid' => 'PF', 'sku' => 'FRIES', 'name' => 'Fries', 'page_name' => 'Meals', 'qty' => 1, 'refunded_qty' => 0, 'unit_price_centavos' => 5_000,
                'line_gross_centavos' => 5_000, 'discount_code' => 'T_SENIOR', 'discount_kind' => 'percent_line', 'discount_centavos' => 1_500, 'line_net_centavos' => 3_500, 'vat_exempt' => false],
        ],
        [['method' => 'CASH', 'amount_centavos' => 20_000, 'provider' => null, 'card_brand' => null]],
    );
}

it('dates an instant in Manila and gives a date range its UTC bounds', function (): void {
    expect(BusinessDate::of('2026-11-02T16:30:00Z', 'Asia/Manila'))->toBe('2026-11-03')
        ->and(BusinessDate::of('2026-11-02T15:59:59Z', 'Asia/Manila'))->toBe('2026-11-02')
        ->and(BusinessDate::utcBounds('2026-11-03', '2026-11-03', 'Asia/Manila'))->toBe(['2026-11-02T16:00:00Z', '2026-11-03T16:00:00Z']);
});

it('adds a completed sale to the daily, product, discount and payment rows', function (): void {
    $delta = SalesDay::completed(reportSale(), '2026-11-03');

    expect(array_values($delta->daily))->toBe([[
        'date' => '2026-11-03', 'terminal_ulid' => 'T1', 'profile_ulid' => 'P1', 'cashier_user_ulid' => 'U1', 'terminal_code' => 'T01', 'profile_name' => 'Food',
        'cashier_name' => 'Cash One', 'sale_count' => 1, 'qty' => 2, 'gross_centavos' => 16_200, 'discount_centavos' => 4_700, 'net_centavos' => 11_500,
        'vatable_centavos' => 3_125, 'vat_centavos' => 375, 'vat_exempt_centavos' => 8_000,
    ]])->and(array_column(array_values($delta->product), 'net_centavos'))->toBe([8_000, 3_500])
        ->and(array_values($delta->discount))->toBe([
            ['date' => '2026-11-03', 'terminal_ulid' => 'T1', 'discount_code' => 'T_SCPWD', 'line_count' => 1, 'discount_centavos' => 3_200, 'vat_exempt_centavos' => 8_000],
            ['date' => '2026-11-03', 'terminal_ulid' => 'T1', 'discount_code' => 'T_SENIOR', 'line_count' => 1, 'discount_centavos' => 1_500, 'vat_exempt_centavos' => 0],
        ])->and(array_values($delta->payment))->toBe([['date' => '2026-11-03', 'terminal_ulid' => 'T1', 'method' => 'CASH', 'payment_count' => 1, 'amount_centavos' => 11_500]]);
});

it('adds a refund on its own date to the sale\'s row and the product', function (): void {
    $delta = SalesDay::refunded(reportSale(), ['id' => 'R1', 'amount_centavos' => 3_500, 'lines' => [['line_no' => 2, 'qty' => 1, 'amount_centavos' => 3_500]]], '2026-11-05');

    expect(array_values($delta->daily)[0])->toMatchArray(['date' => '2026-11-05', 'terminal_ulid' => 'T1', 'refund_count' => 1, 'refund_centavos' => 3_500])
        ->and(array_values($delta->daily)[0])->not->toHaveKey('sale_count')
        ->and(array_values($delta->product))->toBe([['date' => '2026-11-05', 'terminal_ulid' => 'T1', 'profile_ulid' => 'P1', 'product_ulid' => 'PF', 'sku' => 'FRIES', 'name' => 'Fries',
            'page_name' => 'Meals', 'refund_qty' => 1, 'refund_centavos' => 3_500]])
        ->and(SalesDay::voidCounters(reportSale()))->toBe(['void_count' => 1, 'void_centavos' => 11_500]);
});
