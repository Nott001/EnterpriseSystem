<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Users;

use Modules\Identity\Application\Users\UserAdministration;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Shared\Http\StrictFormRequest;

/** `employee_id` links the account to an employee; UserAdministration checks it through EmployeeLookup (ADR 024, spec 07). */
final class CreateUserRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // The username pattern itself is checked by the Username value object.
            'username' => ['required', 'string', 'max:64'],
            'display_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'max:254', 'email:rfc'],
            'roles' => ['required', 'array', 'min:1', 'max:20'],
            'roles.*' => ['required', 'string', 'distinct', RoleCodes::rule()],
            'status' => ['sometimes', 'string', 'in:'.UserRecord::STATUS_ACTIVE.','.UserRecord::STATUS_DISABLED],
            'must_change_password' => ['sometimes', 'boolean'],
            'initial_password' => ['sometimes', 'string', 'in:'.UserAdministration::INITIAL_RESET_LINK.','.UserAdministration::INITIAL_GENERATED],
            'reason' => ['nullable', 'string', 'max:500'],
            'employee_id' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9A-HJKMNP-TV-Z]{26}$/'],
        ];
    }
}
