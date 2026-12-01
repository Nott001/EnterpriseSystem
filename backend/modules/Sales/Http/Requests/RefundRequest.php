<?php

declare(strict_types=1);

namespace Modules\Sales\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/**
 * POST /pos/sales/{id}/refunds: lines by their receipt line number (sale lines have no public ID), a method, a
 * reference for non-cash refunds, a reason and the supervisor's authorization for this sale.
 */
final class RefundRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*' => ['array'],
            'lines.*.line_no' => ['required', 'integer', 'min:1', 'max:200'],
            'lines.*.qty' => ['required', 'integer', 'min:-1000000', 'max:1000000'],
            'method' => ['required', 'string', 'in:CASH,CARD_EXTERNAL,EWALLET_EXTERNAL'],
            'reference_no' => ['nullable', 'prohibited_if:method,CASH', 'string', 'regex:/^[A-Za-z0-9-]{1,40}$/'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'authorization_id' => ['nullable', 'string', 'size:26'],
        ];
    }
}
