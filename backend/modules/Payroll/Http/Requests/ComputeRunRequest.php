<?php

declare(strict_types=1);

namespace Modules\Payroll\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

final class ComputeRunRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'entry_ids' => ['sometimes', 'array', 'min:1', 'max:500'],
            'entry_ids.*' => ['string', 'size:26'],
        ];
    }
}
