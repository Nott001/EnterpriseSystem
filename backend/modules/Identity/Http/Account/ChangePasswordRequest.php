<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Account;

use Modules\Shared\Http\StrictFormRequest;

final class ChangePasswordRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:1024'],
            // Length and content rules are the password policy's (AUTH-02); this only caps the input size.
            'password' => ['required', 'string', 'max:1024'],
        ];
    }
}
