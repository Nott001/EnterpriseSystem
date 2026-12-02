<?php

declare(strict_types=1);

namespace Modules\Payroll\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

final class RejectRunRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:500']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.required' => 'Give a reason for rejecting the run.', 'reason.min' => 'Give a reason for rejecting the run.'];
    }
}
