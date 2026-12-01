<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** PUT /catalog/products/{product}/components: full replace, bundles only. */
final class ComponentsRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'components' => ['present', 'array', 'max:20'],
            'components.*' => ['array:product_id,qty'],
            'components.*.product_id' => ['required', 'string', 'size:26'],
            'components.*.qty' => ['required', 'integer', 'min:1', 'max:9999'],
        ];
    }
}
