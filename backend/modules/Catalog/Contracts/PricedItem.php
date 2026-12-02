<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/** One line priced from a published snapshot (spec 08 §5). Amounts are integer centavos. */
final readonly class PricedItem
{
    /**
     * @param  list<array{group: string, option_id: string, name: string, price_delta_centavos: int}>  $modifiers
     * @param  list<array{product_id: string, sku: string, name: string, qty: int}>  $components
     * @param  list<array{label: string, value: string}>  $receiptAttributes  Custom values the profile shows on receipts.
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
        public string $pageId = '',
        public string $pageName = '',
        public array $receiptAttributes = [],
        public bool $active = true,
    ) {}
}
