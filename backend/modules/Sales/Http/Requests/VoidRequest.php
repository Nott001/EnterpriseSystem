<?php

declare(strict_types=1);

namespace Modules\Sales\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST /pos/sales/{id}/void: a reason and the supervisor's authorization for this sale. */
final class VoidRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'authorization_id' => ['nullable', 'string', 'size:26'],
        ];
    }
}
