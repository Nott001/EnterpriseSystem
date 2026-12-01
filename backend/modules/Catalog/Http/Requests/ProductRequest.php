<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST creates a product (type fixed from then on); PATCH edits the rest. Prices ≤ ₱10,000,000.00 (VAL-07). */
final class ProductRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $patch = $this->isMethod('PATCH');
        $required = $patch ? ['sometimes', 'required'] : ['required'];

        return array_merge($patch ? [] : ['type' => ['required', 'string', 'in:item,bundle']], [
            'sku' => [...$required, 'string', 'regex:/^[A-Z0-9][A-Z0-9_.-]{0,39}$/'],
            'barcode' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9A-Za-z-]{1,64}$/'],
            'name' => [...$required, 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'base_price_centavos' => [...$required, 'integer', 'min:1', 'max:1000000000'],
            'bundle_discount_ppm' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'discount_eligible' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }
}
