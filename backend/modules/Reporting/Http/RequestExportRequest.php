<?php

declare(strict_types=1);

namespace Modules\Reporting\Http;

use Modules\Shared\Http\StrictFormRequest;

/** POST /reports/exports (spec 11 §4). Parameters are the report's own query parameters; the report checks them. */
final class RequestExportRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'report' => ['required', 'string', 'max:64'],
            'format' => ['required', 'string', 'in:csv,pdf'],
            'reason' => ['required', 'string', 'max:255'],
            'params' => ['sometimes', 'array'],
            'params.*' => ['nullable'],
            'params.*.*' => ['nullable', 'string', 'max:100'],
            'columns' => ['sometimes', 'array', 'max:100'],
            'columns.*' => ['required', 'string', 'distinct', 'max:64'],
        ];
    }
}
