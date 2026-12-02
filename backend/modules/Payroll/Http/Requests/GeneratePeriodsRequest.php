<?php

declare(strict_types=1);

namespace Modules\Payroll\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

final class GeneratePeriodsRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'payroll_group' => ['required', 'string', 'in:SEMI_MONTHLY,MONTHLY'],
        ];
    }
}
