<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Employees;

use Modules\Shared\Http\StrictFormRequest;

/** multipart/form-data: `photo` and `consent`. Consent, size and type are checked by EmployeePhotos (VAL-05). */
final class UploadPhotoRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'file'],
            'consent' => ['sometimes', 'nullable', 'string', 'max:5'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'photo.required' => 'Choose a photo to upload.',
            'photo.file' => 'Choose a photo to upload.',
            'photo.uploaded' => 'The photo must be 5 MB or smaller.',
        ];
    }
}
