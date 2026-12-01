<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Organisation;

use Modules\Shared\Http\StrictFormRequest;

/** POST creates (code and title required); PATCH edits title, department and active (the code is fixed). */
final class PositionRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $department = ['sometimes', 'nullable', 'string', 'regex:/^[0-9A-HJKMNP-TV-Z]{26}$/'];
        if ($this->isMethod('PATCH')) {
            return [
                'title' => ['sometimes', 'required', 'string', 'max:100'],
                'department_id' => $department,
                'active' => ['sometimes', 'boolean'],
            ];
        }

        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_-]{1,16}$/'],
            'title' => ['required', 'string', 'max:100'],
            'department_id' => $department,
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
