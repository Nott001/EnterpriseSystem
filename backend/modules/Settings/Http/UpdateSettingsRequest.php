<?php

declare(strict_types=1);

namespace Modules\Settings\Http;

use Modules\Shared\Http\StrictFormRequest;

/** `{ "values": { key: value, … } }`. Keys and values are checked against the group's definitions in the use case. */
final class UpdateSettingsRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'values' => ['required', 'array', 'min:1'],
            'values.*' => ['present'],
            // Items of a JSON-list setting (security.mfa_extra_roles).
            'values.*.*' => ['present'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'values.required' => 'Send at least one setting to change.',
            'values.min' => 'Send at least one setting to change.',
            'values.array' => 'Send the settings as an object of key and value pairs.',
        ];
    }
}
