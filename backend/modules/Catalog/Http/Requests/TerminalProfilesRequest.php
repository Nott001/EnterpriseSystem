<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** PUT /catalog/terminals/{terminal}/profiles: at least one profile, exactly one default. */
final class TerminalProfilesRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'profiles' => ['required', 'array', 'min:1', 'max:20'],
            'profiles.*' => ['array:profile_id,is_default'],
            'profiles.*.profile_id' => ['required', 'string', 'size:26'],
            'profiles.*.is_default' => ['required', 'boolean'],
        ];
    }
}
