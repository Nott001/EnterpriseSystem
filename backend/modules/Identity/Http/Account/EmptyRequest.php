<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Account;

use Modules\Shared\Http\StrictFormRequest;

/** An action without a body: any field sent is rejected. */
final class EmptyRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
