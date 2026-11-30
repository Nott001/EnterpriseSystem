<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Users;

use Modules\Shared\Http\StrictFormRequest;

final class SetRolesRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'roles' => ['present', 'array', 'min:1', 'max:20'],
            'roles.*' => ['required', 'string', 'distinct', RoleCodes::rule()],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
