<?php

declare(strict_types=1);

namespace Modules\Sales\Domain\Pricing;

final readonly class PricedCartLine
{
    public function __construct(
        public int $unitPriceCentavos,
        public int $lineGrossCentavos,
        public string $discountKind,
        public int $discountCentavos,
        public int $lineNetCentavos,
        public bool $vatExempt,
        /** The VAT part of a statutory discount ("VAT exemption"); the rest is the 20% discount. */
        public int $vatExemptionCentavos,
    ) {}

    /** @return array<string, int|bool> */
    public function toArray(): array
    {
        return [
            'unit_price_centavos' => $this->unitPriceCentavos,
            'line_gross_centavos' => $this->lineGrossCentavos,
            'discount_centavos' => $this->discountCentavos,
            'line_net_centavos' => $this->lineNetCentavos,
            'vat_exempt' => $this->vatExempt,
            'vat_exemption_centavos' => $this->vatExemptionCentavos,
        ];
    }
}
