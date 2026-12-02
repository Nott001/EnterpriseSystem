<?php

declare(strict_types=1);

namespace Modules\Sales\Domain\Pricing;

/**
 * One cart line, priced from the snapshot: `priceCentavos` is the placement's override or the product's base price
 * (a bundle's own price), and `modifierDeltasCentavos` the chosen options' deltas.
 */
final readonly class CartLine
{
    /**
     * @param  'item'|'bundle'  $kind
     * @param  list<int>  $modifierDeltasCentavos
     */
    public function __construct(
        public string $kind,
        public int $priceCentavos,
        public array $modifierDeltasCentavos,
        public int $qty,
        public bool $discountEligible,
        public ?int $bundleDiscountPpm,
        public ?LineDiscount $discount,
        public ?string $reference = null,
    ) {}
}
