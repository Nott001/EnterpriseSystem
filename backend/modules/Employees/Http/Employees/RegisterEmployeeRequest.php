<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Employees;

use Modules\Shared\Http\StrictFormRequest;

final class RegisterEmployeeRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return EmployeeRules::rules(true);
    }
}
