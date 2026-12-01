<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Employees;

use Modules\Shared\Http\StrictFormRequest;

/** Partial update: absent keys are unchanged; null clears an optional field (unknown keys such as employee_no → 422). */
final class UpdateEmployeeRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return EmployeeRules::rules(false);
    }
}
