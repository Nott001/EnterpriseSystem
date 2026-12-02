<?php

declare(strict_types=1);

namespace Modules\Payroll\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

final class ActivateRuleSetRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['effective_from' => ['required', 'date_format:Y-m-d']];
    }
}
