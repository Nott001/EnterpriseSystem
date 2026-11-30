<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Auth\Requests;

use Modules\Shared\Http\StrictFormRequest;

final class ReauthRequest extends StrictFormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'password' => ['required_without:code', 'prohibits:code', 'string', 'max:1024'],
            'code' => ['required_without:password', 'string', 'max:32'],
        ];
    }
}
