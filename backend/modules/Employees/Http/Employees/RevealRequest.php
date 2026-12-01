<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Employees;

use Modules\Employees\Application\EmployeeFields;
use Modules\Shared\Http\StrictFormRequest;

final class RevealRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'fields' => ['required', 'array', 'min:1', 'max:'.count(EmployeeFields::SENSITIVE)],
            'fields.*' => ['required', 'string', 'distinct', 'in:'.implode(',', EmployeeFields::SENSITIVE)],
        ];
    }
}
