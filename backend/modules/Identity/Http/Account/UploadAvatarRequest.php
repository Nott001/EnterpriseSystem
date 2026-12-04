<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Account;

use Modules\Shared\Http\StrictFormRequest;

/** multipart/form-data: `image`. Size and type are checked by MyProfile (VAL-05, ADR 043). */
final class UploadAvatarRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'image' => ['required', 'file'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'image.required' => 'Choose a picture to upload.',
            'image.file' => 'Choose a picture to upload.',
            'image.uploaded' => 'The picture must be 5 MB or smaller.',
        ];
    }
}
