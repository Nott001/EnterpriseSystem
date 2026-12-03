<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Modules\Shared\Http\StrictFormRequest;

final class IncidentNoteRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['note' => ['required', 'string', 'min:2', 'max:5000', NoPan::rule()]];
    }
}
