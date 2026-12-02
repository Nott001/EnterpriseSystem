<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Modules\Catalog\Contracts\DiscountTypeInfo;
use Modules\Catalog\Contracts\PricedItem;
use Modules\Catalog\Contracts\PublishedProfile;
use Modules\Sales\Domain\Pricing\SaleTotals;

/** A cart priced by the server from the current published version (spec 09 §2 step 8, ADR 030 item 2). */
final readonly class PricedCart
{
    /**
     * @param  list<PricedItem>  $items
     * @param  list<int>  $qtys
     * @param  list<?DiscountTypeInfo>  $discounts
     * @param  list<?string>  $references  Plain discount references, only for lines whose type requires one.
     * @param  list<array{method: string, amount_centavos: int, provider: ?string, reference_no: ?string, card_brand: ?string, card_last4: ?string}>  $payments
     */
    public function __construct(
        public PublishedProfile $profile,
        public array $items,
        public array $qtys,
        public array $discounts,
        public array $references,
        public array $payments,
        public SaleTotals $totals,
    ) {}

    /**
     * The quote the client compares with its own calculation. References are never echoed.
     *
     * @return array<string, mixed>
     */
    public function quote(): array
    {
        $lines = [];
        foreach ($this->items as $i => $item) {
            $lines[] = [
                'product_id' => $item->productId, 'sku' => $item->sku, 'name' => $item->name, 'type' => $item->type, 'qty' => $this->qtys[$i],
                'modifiers' => array_map(fn (array $m) => ['option_id' => $m['option_id'], 'name' => $m['name'], 'price_delta_centavos' => $m['price_delta_centavos']], $item->modifiers),
                'discount_code' => $this->discounts[$i]?->code,
            ] + $this->totals->lines[$i]->toArray();
        }
        $totals = $this->totals->toArray();
        unset($totals['lines']);

        return ['profile_id' => $this->profile->id, 'profile_version' => $this->profile->version, 'lines' => $lines] + $totals;
    }
}
