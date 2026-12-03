<?php

declare(strict_types=1);

namespace Modules\Payroll\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/**
 * POST: a new draft (`code`, `name`, `definition`) or a clone (`from_id`, optionally a new `code` and `name`).
 * PATCH: a draft's `name` and `definition`. The definition's own keys are checked strictly by RuleSetValidator,
 * so this request lets any nesting through under `definition`.
 */
final class RuleSetRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $patch = $this->isMethod('PATCH');
        $nested = [];
        foreach (range(1, 5) as $depth) {
            $nested['definition'.str_repeat('.*', $depth)] = ['nullable'];
        }

        return array_merge($patch ? [] : [
            'from_id' => ['sometimes', 'string', 'size:26'],
            'code' => ['sometimes', 'string', 'regex:/^[A-Z][A-Z0-9_]{0,31}$/'],
        ], [
            'name' => ['sometimes', 'string', 'min:1', 'max:100'],
            'definition' => ['sometimes', 'array'],
        ], $nested);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.regex' => 'Use capital letters, digits and underscores, starting with a letter (at most 32).'];
    }
}
