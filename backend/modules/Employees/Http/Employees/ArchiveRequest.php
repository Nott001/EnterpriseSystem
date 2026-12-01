<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Employees;

use Modules\Shared\Http\StrictFormRequest;

final class ArchiveRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date_separated' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
