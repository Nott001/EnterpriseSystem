<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Auth\Requests;

use Modules\Shared\Http\StrictFormRequest;

final class ForgotPasswordRequest extends StrictFormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:254'],
        ];
    }
}
