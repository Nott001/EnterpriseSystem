<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** PUT /catalog/pages/{page}/items: full replace of the placements; list order is the position. */
final class PageItemsRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['present', 'array', 'max:200'],
            'items.*' => ['array:product_id,price_override_centavos,tile_color,attributes'],
            'items.*.product_id' => ['required', 'string', 'size:26'],
            'items.*.price_override_centavos' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000000'],
            'items.*.tile_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'items.*.attributes' => ['sometimes', 'nullable', 'array', 'max:20'],
            'items.*.attributes.*' => ['nullable'],
        ];
    }
}
