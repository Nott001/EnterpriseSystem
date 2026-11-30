<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Users;

use Modules\Shared\Http\StrictFormRequest;

/** Disable and reset MFA need a reason (spec 05 §5). */
final class ReasonRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }
}
