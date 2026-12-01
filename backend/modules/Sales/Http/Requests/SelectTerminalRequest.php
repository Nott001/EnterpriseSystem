<?php

declare(strict_types=1);

namespace Modules\Sales\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST /pos/context/terminal. */
final class SelectTerminalRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['terminal_id' => ['required', 'string', 'size:26']];
    }
}
