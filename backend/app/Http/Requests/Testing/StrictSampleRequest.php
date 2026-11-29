<?php

declare(strict_types=1);

namespace App\Http\Requests\Testing;

use Modules\Shared\Http\StrictFormRequest;

/** Sample request for the testing-only `POST /api/v1/_test/strict` route. */
final class StrictSampleRequest extends StrictFormRequest
{
    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:50',
            'items' => 'array|max:10',
            'items.*.qty' => 'integer|min:1|max:9999',
        ];
    }
}
