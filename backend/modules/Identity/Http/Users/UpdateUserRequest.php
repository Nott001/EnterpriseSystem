<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Users;

use Modules\Shared\Http\StrictFormRequest;

final class UpdateUserRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'display_name' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'nullable', 'string', 'max:254', 'email:rfc'],
            // null unlinks the account from its employee.
            'employee_id' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9A-HJKMNP-TV-Z]{26}$/'],
            // Required by UserAdministration when employee_id changes (ADR 034 item 2).
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
