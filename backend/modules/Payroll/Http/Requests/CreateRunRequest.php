<?php

declare(strict_types=1);

namespace Modules\Payroll\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

final class CreateRunRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'period_id' => ['required', 'string', 'size:26'],
            'rule_set_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'rule_set_override_reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
