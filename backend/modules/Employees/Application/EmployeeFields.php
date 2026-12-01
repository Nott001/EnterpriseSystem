<?php

declare(strict_types=1);

namespace Modules\Employees\Application;

use Modules\Audit\Contracts\FieldClassification;

/**
 * The single map of employee fields (DATA-01): their API names, data class, and who may reveal them (ADR 028
 * items 2–4). The presenter, reveal, export, audit redaction and docs/privacy/data-inventory.md all read it.
 */
final class EmployeeFields
{
    public const SUBJECT = 'employee';

    /** Masked in every GET and revealed one field at a time (ADR 028 item 2). */
    public const SENSITIVE = [
        'birthdate', 'civil_status', 'dependents',
        'mobile', 'personal_email', 'street', 'barangay',
        'sss', 'tin', 'philhealth', 'pagibig', 'bank_account',
        'emergency_name', 'emergency_relationship', 'emergency_phone',
        'education_attainment', 'education_school', 'education_year',
    ];

    /** Masked as "•••• " + the last 4 digits; every other sensitive field is fully hidden (ADR 028 item 4). */
    public const LAST_FOUR = ['sss', 'tin', 'philhealth', 'pagibig', 'bank_account'];

    /** What employees.read_pay_ids may reveal (Payroll Officer, ADR 028 item 3). */
    public const PAY_IDS = ['sss', 'tin', 'philhealth', 'pagibig', 'bank_account'];

    /** What a caller with only employees.read_directory sees (IT Admin, ADR 028 item 3). */
    public const DIRECTORY = ['id', 'employee_no', 'display_name'];

    /** Encrypted at rest (CRY-03); exported only when ticked by someone who may reveal them (ADR 028 item 12). */
    public const ENCRYPTED = [
        'birthdate', 'mobile', 'personal_email', 'street', 'barangay',
        'sss', 'tin', 'philhealth', 'pagibig', 'bank_account',
        'emergency_name', 'emergency_relationship', 'emergency_phone',
        'education_attainment', 'education_school', 'education_year',
    ];

    /** @var array<string, FieldClassification> */
    private const CLASSES = [
        'employee_no' => FieldClassification::Internal,
        'first_name' => FieldClassification::PI,
        'middle_name' => FieldClassification::PI,
        'surname' => FieldClassification::PI,
        'suffix' => FieldClassification::PI,
        'sex' => FieldClassification::PI,
        'birthdate' => FieldClassification::SPI,
        'civil_status' => FieldClassification::SPI,
        'dependents' => FieldClassification::SPI,
        'mobile' => FieldClassification::PI,
        'personal_email' => FieldClassification::PI,
        'street' => FieldClassification::PI,
        'barangay' => FieldClassification::PI,
        'city' => FieldClassification::Internal,
        'province' => FieldClassification::Internal,
        'zip_code' => FieldClassification::Internal,
        'sss' => FieldClassification::SPI,
        'tin' => FieldClassification::SPI,
        'philhealth' => FieldClassification::SPI,
        'pagibig' => FieldClassification::SPI,
        'department_id' => FieldClassification::Internal,
        'position_id' => FieldClassification::Internal,
        'employment_status' => FieldClassification::Internal,
        'date_hired' => FieldClassification::Internal,
        'date_separated' => FieldClassification::Internal,
        'separation_reason' => FieldClassification::Internal,
        'status' => FieldClassification::Internal,
        'basic_rate_centavos' => FieldClassification::Confidential,
        'honorarium_rate_centavos' => FieldClassification::Confidential,
        'other_rate_centavos' => FieldClassification::Confidential,
        'default_basic_hours_x100' => FieldClassification::Confidential,
        'payroll_group' => FieldClassification::Internal,
        'bank_name' => FieldClassification::Confidential,
        'bank_account' => FieldClassification::SPI,
        'emergency_name' => FieldClassification::PI,
        'emergency_relationship' => FieldClassification::PI,
        'emergency_phone' => FieldClassification::PI,
        'education_attainment' => FieldClassification::SPI,
        'education_school' => FieldClassification::SPI,
        'education_year' => FieldClassification::SPI,
        'photo' => FieldClassification::PI,
        'photo_consent_at' => FieldClassification::PI,
    ];

    /** @return array<string, FieldClassification> */
    public static function classes(): array
    {
        return self::CLASSES;
    }

    /**
     * The sensitive fields this caller may reveal, from their permissions.
     *
     * @param  callable(string): bool  $can
     * @return list<string>
     */
    public static function revealable(callable $can): array
    {
        if ($can('employees.read_sensitive')) {
            return self::SENSITIVE;
        }

        return $can('employees.read_pay_ids') ? self::PAY_IDS : [];
    }
}
