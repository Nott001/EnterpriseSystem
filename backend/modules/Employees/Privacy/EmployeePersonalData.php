<?php

declare(strict_types=1);

namespace Modules\Employees\Privacy;

use Modules\Audit\Contracts\FieldClassification;
use Modules\Employees\Application\EmployeeFields;
use Modules\Employees\Infrastructure\Persistence\EmployeeRepository;
use Modules\Employees\Infrastructure\Persistence\EmployeeSensitiveData;
use Modules\Shared\Application\Privacy\InventoryEntry;
use Modules\Shared\Application\Privacy\PersonalDataProvider;
use Modules\Shared\Application\Privacy\PersonalDataSet;
use Modules\Shared\Application\Privacy\SubjectRef;

/** Everything Employees holds about one employee (spec 12 2.1). */
final readonly class EmployeePersonalData implements PersonalDataProvider
{
    public function __construct(
        private EmployeeRepository $employees,
        private EmployeeSensitiveData $sensitive,
    ) {}

    public function module(): string
    {
        return 'employees';
    }

    public function collect(SubjectRef $subject): PersonalDataSet
    {
        $employee = $subject->employeeUlid === null ? null : $this->employees->findByUlid($subject->employeeUlid);
        if ($employee === null) {
            return new PersonalDataSet;
        }

        $plain = $this->sensitive->read($employee);
        $record = [
            'id' => $employee->ulid,
            'employee_no' => $employee->employee_no,
            'first_name' => $employee->first_name,
            'middle_name' => $employee->middle_name,
            'surname' => $employee->surname,
            'suffix' => $employee->suffix,
            'sex' => $employee->sex,
            'civil_status' => $employee->civil_status,
            'dependents' => $employee->dependents,
            'city' => $employee->city,
            'province' => $employee->province,
            'zip_code' => $employee->zip_code,
            'department' => $employee->department?->name,
            'position' => $employee->position?->title,
            'employment_status' => $employee->employment_status,
            'date_hired' => $employee->date_hired,
            'date_separated' => $employee->date_separated,
            'separation_reason' => $employee->separation_reason,
            'status' => $employee->status,
            'basic_rate_centavos' => $employee->basic_rate_centavos,
            'honorarium_rate_centavos' => $employee->honorarium_rate_centavos,
            'other_rate_centavos' => $employee->other_rate_centavos,
            'default_basic_hours_x100' => $employee->default_basic_hours_x100,
            'payroll_group' => $employee->payroll_group,
            'bank_name' => $employee->bank_name,
            'photo' => $employee->photo_key === null ? null : 'present',
            'photo_consent_at' => $employee->photo_consent_at,
            ...$plain,
        ];

        return new PersonalDataSet(
            json: ['employee' => $record],
            datasets: ['employees' => [array_map(static fn (mixed $v): string|int|null => is_bool($v) ? (int) $v : $v, $record)]],
        );
    }

    public function inventory(): array
    {
        $entries = [];
        foreach (EmployeeFields::classes() as $field => $class) {
            $entries[] = new InventoryEntry(
                'hr_employees',
                $field,
                $class->value,
                $this->purpose($field),
                $this->basis($class),
                'employees.master',
                $this->roles($field, $class),
            );
        }

        return $entries;
    }

    private static function purpose(string $field): string
    {
        return match (true) {
            in_array($field, ['sss', 'tin', 'philhealth', 'pagibig'], true) => 'Statutory contributions and tax reporting',
            in_array($field, ['birthdate', 'civil_status', 'dependents'], true) => 'Hiring eligibility and statutory computation',
            in_array($field, ['mobile', 'personal_email', 'street', 'barangay', 'city', 'province', 'zip_code', 'emergency_name', 'emergency_relationship', 'emergency_phone'], true) => 'Contacting the employee or their emergency contact',
            in_array($field, ['basic_rate_centavos', 'honorarium_rate_centavos', 'other_rate_centavos', 'default_basic_hours_x100', 'bank_account', 'bank_name'], true) => 'Paying the employee',
            in_array($field, ['photo', 'photo_consent_at'], true) => 'Identifying the employee on their profile',
            default => 'Employment administration',
        };
    }

    private static function basis(FieldClassification $class): string
    {
        return match ($class) {
            FieldClassification::PI => 'Employment contract',
            FieldClassification::SPI => 'Legal obligation',
            FieldClassification::Confidential => 'Employment contract',
            default => 'Employment contract',
        };
    }

    /** @return list<string> */
    private static function roles(string $field, FieldClassification $class): array
    {
        if ($field === 'photo' || $field === 'photo_consent_at') {
            return ['SUPER_ADMIN', 'ADMIN', 'HR', 'PAYROLL_OFFICER', 'PAYROLL_APPROVER', 'AUDITOR'];
        }
        if (in_array($field, EmployeeFields::SENSITIVE, true)) {
            return in_array($field, EmployeeFields::PAY_IDS, true)
                ? ['SUPER_ADMIN', 'HR', 'PAYROLL_OFFICER']
                : ['SUPER_ADMIN', 'HR'];
        }

        return ['SUPER_ADMIN', 'ADMIN', 'HR', 'PAYROLL_OFFICER', 'PAYROLL_APPROVER', 'AUDITOR'];
    }
}
