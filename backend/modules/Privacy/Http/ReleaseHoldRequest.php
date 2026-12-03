<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Modules\Shared\Http\StrictFormRequest;

final class ReleaseHoldRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }
}
