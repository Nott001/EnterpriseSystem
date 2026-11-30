<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Auth\Requests;

use Modules\Shared\Http\StrictFormRequest;

final class ResetPasswordRequest extends StrictFormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }
}
