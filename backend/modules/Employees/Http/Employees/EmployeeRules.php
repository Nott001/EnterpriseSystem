<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Employees;

/**
 * Field rules shared by registration and update (spec 07 §2, ADR 028 item 11). Government ID formats, the age
 * rule and department/position checks live in EmployeeRegistry, which owns the messages.
 */
final class EmployeeRules
{
    /** Letters in any script, spaces, ".", "'" and "-". */
    public const NAME = '/^[\p{L}\p{M}][\p{L}\p{M} .\'-]*$/u';

    public const ULID = 'regex:/^[0-9A-HJKMNP-TV-Z]{26}$/';

    /**
     * @param  bool  $creating  Required fields are required on create; on update they may be absent but not null.
     * @return array<string, list<string>>
     */
    public static function rules(bool $creating): array
    {
        $required = $creating ? ['required'] : ['sometimes', 'required'];
        $optional = ['sometimes', 'nullable'];
        $money = ['integer', 'min:0', 'max:100000000'];

        return [
            'first_name' => [...$required, 'string', 'max:100', 'regex:'.self::NAME],
            'middle_name' => [...$optional, 'string', 'max:100', 'regex:'.self::NAME],
            'surname' => [...$required, 'string', 'max:100', 'regex:'.self::NAME],
            'suffix' => [...$optional, 'string', 'max:10', 'regex:'.self::NAME],
            'sex' => [...$required, 'string', 'in:male,female'],
            'birthdate' => [...$required, 'date_format:Y-m-d', 'after:1900-01-01'],
            'civil_status' => [...$required, 'string', 'in:single,married,widowed,separated'],
            'dependents' => ['sometimes', 'integer', 'min:0', 'max:20'],
            'mobile' => [...$optional, 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{7,20}$/'],
            'personal_email' => [...$optional, 'string', 'max:254', 'email:rfc'],
            'street' => [...$optional, 'string', 'max:200'],
            'barangay' => [...$optional, 'string', 'max:100'],
            'city' => [...$optional, 'string', 'max:100'],
            'province' => [...$optional, 'string', 'max:100'],
            'zip_code' => [...$optional, 'string', 'regex:/^[0-9]{4}$/'],
            // Format checked by GovernmentId so the message names the expected layout.
            'sss' => [...$optional, 'string', 'max:20'],
            'tin' => [...$optional, 'string', 'max:20'],
            'philhealth' => [...$optional, 'string', 'max:20'],
            'pagibig' => [...$optional, 'string', 'max:20'],
            'department_id' => [...$required, 'string', self::ULID],
            'position_id' => [...$required, 'string', self::ULID],
            'employment_status' => [...$required, 'string', 'in:regular,probationary,contractual,part_time,project'],
            'date_hired' => [...$required, 'date_format:Y-m-d', 'after:1900-01-01'],
            'basic_rate_centavos' => ['sometimes', ...$money],
            'honorarium_rate_centavos' => ['sometimes', ...$money],
            'other_rate_centavos' => ['sometimes', ...$money],
            'default_basic_hours_x100' => ['sometimes', 'integer', 'min:0', 'max:99999'],
            'payroll_group' => ['sometimes', 'string', 'in:SEMI_MONTHLY,MONTHLY'], // ADR 034 item 3
            'bank_name' => [...$optional, 'string', 'max:100'],
            'bank_account' => [...$optional, 'string', 'max:34', 'regex:/^[0-9][0-9 -]*$/'],
            'emergency_name' => [...$optional, 'string', 'max:100'],
            'emergency_relationship' => [...$optional, 'string', 'max:50'],
            'emergency_phone' => [...$optional, 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{7,20}$/'],
            'education_attainment' => [...$optional, 'string', 'max:100'],
            'education_school' => [...$optional, 'string', 'max:150'],
            'education_year' => [...$optional, 'integer', 'min:1900', 'max:2100'],
        ];
    }

    /** @return list<string> Every key a create or update body may carry. */
    public static function fields(): array
    {
        return array_keys(self::rules(true));
    }
}
