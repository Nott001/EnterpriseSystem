<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST creates a subpage; PATCH renames it or changes its icon or layout (columns 2–8, tile size S/M/L). */
final class PageRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $patch = $this->isMethod('PATCH');

        return [
            'name' => [$patch ? 'sometimes' : 'required', 'required', 'string', 'max:64'],
            'icon' => ['sometimes', 'nullable', 'string', 'regex:/^[a-z0-9-]{1,32}$/'],
            'layout' => ['sometimes', 'array:columns,tile_size,show_images,show_prices'],
            'layout.columns' => ['sometimes', 'integer', 'min:2', 'max:8'],
            'layout.tile_size' => ['sometimes', 'string', 'in:S,M,L'],
            'layout.show_images' => ['sometimes', 'boolean'],
            'layout.show_prices' => ['sometimes', 'boolean'],
        ];
    }
}
