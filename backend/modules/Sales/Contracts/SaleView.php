<?php

declare(strict_types=1);

namespace Modules\Sales\Contracts;

/**
 * A stored sale for reports (spec 09 §10): the header with its totals, the lines with their snapshots and refunded
 * quantities, and the payments. Amounts are integer centavos; times are ISO 8601 UTC. Discount references are
 * never included.
 */
final readonly class SaleView
{
    /**
     * @param  array{total_qty: int, gross_total_centavos: int, discount_total_centavos: int, amount_due_centavos: int, vatable_sales_centavos: int, vat_amount_centavos: int, vat_exempt_sales_centavos: int, paid_total_centavos: int, change_centavos: int}  $totals
     * @param  list<array{line_no: int, product_ulid: string, sku: string, name: string, page_name: ?string, qty: int, refunded_qty: int, unit_price_centavos: int, line_gross_centavos: int, discount_code: ?string, discount_kind: string, discount_centavos: int, line_net_centavos: int, vat_exempt: bool}>  $lines
     * @param  list<array{method: string, amount_centavos: int, provider: ?string, card_brand: ?string}>  $payments
     */
    public function __construct(
        public string $id,
        public string $receiptNo,
        public string $terminalUlid,
        public string $terminalCode,
        public string $shiftUlid,
        public string $cashierUserUlid,
        public string $cashierName,
        public string $profileUlid,
        public string $profileName,
        public int $profileVersion,
        public string $taxMode,
        public int $vatPpm,
        public string $status,
        public string $completedAt,
        public ?string $voidedAt,
        public array $totals,
        public array $lines,
        public array $payments,
    ) {}
}
