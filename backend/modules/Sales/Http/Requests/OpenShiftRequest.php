<?php

declare(strict_types=1);

namespace Modules\Sales\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST /pos/shifts: the opening float, ₱0 to ₱1,000,000. */
final class OpenShiftRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['opening_float_centavos' => ['required', 'integer', 'min:0', 'max:100000000']];
    }
}
