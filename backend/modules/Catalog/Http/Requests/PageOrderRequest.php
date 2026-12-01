<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** PUT /catalog/profiles/{profile}/pages/order: every page ULID once, in the new order. */
final class PageOrderRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'page_ids' => ['present', 'array', 'max:30'],
            'page_ids.*' => ['string', 'size:26'],
        ];
    }
}
