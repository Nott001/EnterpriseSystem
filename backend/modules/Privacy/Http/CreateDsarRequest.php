<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Illuminate\Validation\Rule;
use Modules\Privacy\Domain\Dsar;
use Modules\Shared\Http\StrictFormRequest;

final class CreateDsarRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(Dsar::TYPES)],
            'requester_name' => ['required', 'string', 'max:200', NoPan::rule()],
            'requester_contact' => ['required', 'string', 'max:300', NoPan::rule()],
            'subject_employee_id' => ['nullable', 'required_without:subject_user_id', 'string', 'regex:'.PlaceHoldRequest::ULID_PATTERN],
            'subject_user_id' => ['nullable', 'required_without:subject_employee_id', 'string', 'regex:'.PlaceHoldRequest::ULID_PATTERN],
        ];
    }
}
