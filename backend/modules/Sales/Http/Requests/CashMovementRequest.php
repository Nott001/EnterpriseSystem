<?php

declare(strict_types=1);

namespace Modules\Sales\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST /pos/shifts/{id}/cash-movements: paid-in or paid-out up to ₱10,000 with a reason (ADR 030 item 13). */
final class CashMovementRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:paid_in,paid_out'],
            'amount_centavos' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason' => ['required', 'string', 'min:3', 'max:200'],
        ];
    }
}
