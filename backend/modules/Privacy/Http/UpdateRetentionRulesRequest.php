<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Modules\Shared\Http\StrictFormRequest;

final class UpdateRetentionRulesRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rules' => ['required', 'array', 'min:1', 'max:50'],
            'rules.*.category' => ['required', 'string', 'max:48', 'distinct'],
            'rules.*.retain_days' => ['required', 'integer', 'min:0', 'max:36500'],
            'rules.*.basis_note' => ['required', 'string', 'max:500'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
