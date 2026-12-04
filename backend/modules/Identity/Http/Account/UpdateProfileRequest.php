<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Account;

use Modules\Shared\Http\StrictFormRequest;

/** PATCH /me/profile (ADR 043): the display name only; username and email stay with administrators. */
final class UpdateProfileRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'display_name' => ['required', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'display_name.required' => 'Enter your display name.',
            'display_name.max' => 'Use 100 characters or fewer.',
        ];
    }
}
