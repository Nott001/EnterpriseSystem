<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain;

/**
 * One line priced from a published snapshot (VAL-07: the client's price is never used). The unit price is the
 * placement's price (override or base) plus the chosen modifier deltas. A bundle's discount is applied by the
 * Sales calculator (spec 09) from bundle_discount_ppm.
 */
final readonly class PricedLine
{
    /**
     * @param  list<array{group: string, option_id: string, name: string, price_delta_centavos: int}>  $modifiers
     * @param  list<array{product_id: string, sku: string, name: string, qty: int}>  $components
     */
    public function __construct(
        public string $productId,
        public string $type,
        public string $sku,
        public string $name,
        public int $basePriceCentavos,
        public int $unitPriceCentavos,
        public ?int $bundleDiscountPpm,
        public bool $discountEligible,
        public array $modifiers,
        public array $components,
    ) {}
}
