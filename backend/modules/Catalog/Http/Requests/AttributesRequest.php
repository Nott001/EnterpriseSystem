<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** PUT /catalog/profiles/{profile}/products/{product}/attributes: the profile's custom values for one product. */
final class AttributesRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'attributes' => ['present', 'array', 'max:20'],
            'attributes.*' => ['nullable'],
        ];
    }
}
