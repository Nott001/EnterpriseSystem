<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Auth\Requests;

use Modules\Shared\Http\StrictFormRequest;

final class LoginRequest extends StrictFormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }
}
