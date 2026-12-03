<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Illuminate\Validation\Rule;
use Modules\Shared\Http\StrictFormRequest;

final class UpdateDsarRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::in(['in_progress', 'denied'])],
            'legal_basis_note' => ['sometimes', 'nullable', 'string', 'max:500', NoPan::rule()],
            'outcome' => ['sometimes', 'nullable', 'string', 'max:5000', NoPan::rule()],
            'due_at' => ['sometimes', 'date'],
            'reason' => ['required_with:due_at', 'string', 'min:3', 'max:500', NoPan::rule()],
        ];
    }
}
