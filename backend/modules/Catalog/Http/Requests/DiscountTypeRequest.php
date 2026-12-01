<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST creates (code and kind fixed from then on); PATCH edits name, rate and flags. */
final class DiscountTypeRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $patch = $this->isMethod('PATCH');

        return array_merge($patch ? [] : [
            'code' => ['required', 'string', 'regex:/^[A-Z][A-Z0-9_]{0,31}$/'],
            'kind' => ['required', 'string', 'in:percent_line,statutory_senior_pwd'],
        ], [
            'name' => [$patch ? 'sometimes' : 'required', 'required', 'string', 'max:64'],
            'rate_ppm' => [$patch ? 'sometimes' : 'required', 'required', 'integer', 'min:0', 'max:1000000'],
            'requires_reference' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }
}
