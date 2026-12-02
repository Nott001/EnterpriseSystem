<?php

declare(strict_types=1);

namespace Modules\Sales\Domain\Pricing;

final readonly class SaleTotals
{
    /** @param  list<PricedCartLine>  $lines */
    public function __construct(
        public array $lines,
        public int $totalQty,
        public int $grossTotalCentavos,
        public int $discountTotalCentavos,
        public int $amountDueCentavos,
        public int $vatableSalesCentavos,
        public int $vatAmountCentavos,
        public int $vatExemptSalesCentavos,
        public ?PaymentSummary $payment,
    ) {}

    /**
     * The shape the shared fixtures and the quote endpoint use.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'lines' => array_map(fn (PricedCartLine $l) => $l->toArray(), $this->lines),
            'total_qty' => $this->totalQty,
            'gross_total_centavos' => $this->grossTotalCentavos,
            'discount_total_centavos' => $this->discountTotalCentavos,
            'amount_due_centavos' => $this->amountDueCentavos,
            'vatable_sales_centavos' => $this->vatableSalesCentavos,
            'vat_amount_centavos' => $this->vatAmountCentavos,
            'vat_exempt_sales_centavos' => $this->vatExemptSalesCentavos,
            'payment' => $this->payment?->toArray(),
        ];
    }
}
