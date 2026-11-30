<?php

declare(strict_types=1);

namespace Modules\Settings\Http;

use Modules\Shared\Http\StrictFormRequest;

/** multipart/form-data with one file field `logo`. Size and type are checked by the use case (VAL-05). */
final class UploadLogoRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'logo' => ['required', 'file'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'logo.required' => 'Choose an image to upload.',
            'logo.file' => 'Choose an image to upload.',
            'logo.uploaded' => 'The logo must be 5 MB or smaller.',
        ];
    }
}
