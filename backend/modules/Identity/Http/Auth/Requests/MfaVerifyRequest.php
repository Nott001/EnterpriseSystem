<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Auth\Requests;

use Modules\Shared\Http\StrictFormRequest;

final class MfaVerifyRequest extends StrictFormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32'],
            'remember_device' => ['sometimes', 'boolean'],
        ];
    }
}
