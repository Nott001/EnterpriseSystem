<?php

declare(strict_types=1);

namespace Modules\Sales\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST /pos/authorizations: supervisor credentials for one action on one sale or shift (spec 09 §5). */
final class AuthorizationRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'max:256'],
            'code' => ['nullable', 'string', 'max:16'],
            'action' => ['required', 'string', 'in:void,refund,variance'],
            'sale_id' => ['required_if:action,void,refund', 'prohibited_unless:action,void,refund', 'nullable', 'string', 'size:26'],
            'shift_id' => ['required_if:action,variance', 'prohibited_unless:action,variance', 'nullable', 'string', 'size:26'],
        ];
    }
}
