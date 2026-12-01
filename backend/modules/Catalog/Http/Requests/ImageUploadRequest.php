<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** multipart/form-data: `image`. Size and type are checked by CatalogImages (VAL-05). */
final class ImageUploadRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'image' => ['required', 'file'],
        ];
    }
}
