<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Organisation;

use Modules\Shared\Http\StrictFormRequest;

/** POST creates (code and name required); PATCH edits name and active (the code is fixed once created). */
final class DepartmentRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->isMethod('PATCH')) {
            return [
                'name' => ['sometimes', 'required', 'string', 'max:100'],
                'active' => ['sometimes', 'boolean'],
            ];
        }

        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_-]{1,16}$/'],
            'name' => ['required', 'string', 'max:100'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
