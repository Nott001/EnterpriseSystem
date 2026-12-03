<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Modules\Shared\Http\StrictFormRequest;

final class UploadDsarAttachmentRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:'.intdiv((int) config('privacy.attachment_max_bytes'), 1024)]];
    }
}
