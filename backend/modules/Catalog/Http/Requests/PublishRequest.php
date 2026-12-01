<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST /catalog/profiles/{profile}/publish: optional note (≤ 255). Re-auth and If-Match are checked elsewhere. */
final class PublishRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
