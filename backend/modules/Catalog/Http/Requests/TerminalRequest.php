<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST creates a terminal (code fixed from then on); PATCH edits name, location and active. */
final class TerminalRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $patch = $this->isMethod('PATCH');

        return array_merge($patch ? [] : ['code' => ['required', 'string', 'regex:/^[A-Z0-9][A-Z0-9_-]{0,15}$/']], [
            'name' => [$patch ? 'sometimes' : 'required', 'required', 'string', 'max:64'],
            'location' => ['sometimes', 'nullable', 'string', 'max:100'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }
}
