<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Account;

use Modules\Shared\Http\StrictFormRequest;

final class ConfirmMfaRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:32']];
    }
}
