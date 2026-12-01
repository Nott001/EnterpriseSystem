<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** PUT /catalog/products/{product}/modifiers: full replace (ADR 029 item 15 limits). */
final class ModifiersRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'groups' => ['present', 'array', 'max:10'],
            'groups.*' => ['array:name,min_select,max_select,options'],
            'groups.*.name' => ['required', 'string', 'max:64'],
            'groups.*.min_select' => ['required', 'integer', 'min:0', 'max:20'],
            'groups.*.max_select' => ['required', 'integer', 'min:1', 'max:20'],
            'groups.*.options' => ['present', 'array', 'max:20'],
            'groups.*.options.*' => ['array:name,price_delta_centavos,active'],
            'groups.*.options.*.name' => ['required', 'string', 'max:64'],
            'groups.*.options.*.price_delta_centavos' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'groups.*.options.*.active' => ['sometimes', 'boolean'],
        ];
    }
}
