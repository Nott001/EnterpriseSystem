<?php

declare(strict_types=1);

namespace Modules\Sales\Domain\Pricing;

final readonly class PaymentSummary
{
    public function __construct(
        public int $paidCashCentavos,
        public int $paidNoncashCentavos,
        public int $changeCentavos,
    ) {}

    public function paidTotalCentavos(): int
    {
        return $this->paidCashCentavos + $this->paidNoncashCentavos;
    }

    /** @return array<string, int> */
    public function toArray(): array
    {
        return [
            'paid_cash_centavos' => $this->paidCashCentavos,
            'paid_noncash_centavos' => $this->paidNoncashCentavos,
            'paid_total_centavos' => $this->paidTotalCentavos(),
            'change_centavos' => $this->changeCentavos,
        ];
    }
}
