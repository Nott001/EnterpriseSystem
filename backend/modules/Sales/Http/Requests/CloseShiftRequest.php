<?php

declare(strict_types=1);

namespace Modules\Sales\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST /pos/shifts/{id}/close: one count per denomination (ADR 030 item 7), an optional note and authorization. */
final class CloseShiftRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'counts' => ['present', 'array', 'max:10'],
            'counts.*.denomination_centavos' => ['required', 'integer', 'distinct'],
            'counts.*.count' => ['required', 'integer', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:500'],
            'authorization_id' => ['nullable', 'string', 'size:26'],
        ];
    }
}
