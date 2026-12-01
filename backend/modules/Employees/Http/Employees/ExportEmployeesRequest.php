<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Employees;

use Modules\Employees\Application\Employees\EmployeeList;
use Modules\Employees\Application\Export\ExportEmployees;
use Modules\Shared\Http\StrictFormRequest;

/** Query string: reason (1–500), columns[] and the list's filter[…]. */
final class ExportEmployeesRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'columns' => ['sometimes', 'array', 'max:'.count(ExportEmployees::allColumns())],
            'columns.*' => ['required', 'string', 'distinct', 'in:'.implode(',', ExportEmployees::allColumns())],
            'filter' => ['sometimes', 'array:'.implode(',', EmployeeList::spec()->filterable)],
            'filter.*' => ['string', 'max:100'],
        ];
    }
}
