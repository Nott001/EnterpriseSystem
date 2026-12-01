<?php

declare(strict_types=1);

namespace Modules\Employees\Tests\Feature\Support;

use Illuminate\Support\Str;
use Modules\Employees\Application\Employees\EmployeeRegistry;
use Modules\Employees\Infrastructure\Persistence\DepartmentRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Infrastructure\Persistence\PositionRecord;

/** Synthetic employee data for feature tests (no real people). */
final class EmployeeFixtures
{
    public static function department(string $code = 'OPS', string $name = 'Operations', bool $active = true): DepartmentRecord
    {
        $now = now()->format('Y-m-d H:i:s.u');

        return DepartmentRecord::query()->create([
            'ulid' => (string) Str::ulid(),
            'code' => $code,
            'name' => $name,
            'active' => $active,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public static function position(?DepartmentRecord $department, string $code = 'CLERK', string $title = 'Clerk', bool $active = true): PositionRecord
    {
        $now = now()->format('Y-m-d H:i:s.u');

        return PositionRecord::query()->create([
            'ulid' => (string) Str::ulid(),
            'code' => $code,
            'title' => $title,
            'department_id' => $department?->id,
            'active' => $active,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Registers through the use case (no HTTP), for tests about later actions.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function employee(array $overrides = [], ?DepartmentRecord $department = null, ?PositionRecord $position = null): EmployeeRecord
    {
        $department ??= DepartmentRecord::query()->first() ?? self::department();
        $position ??= PositionRecord::query()->where('department_id', $department->id)->first() ?? self::position($department, 'P'.random_int(100, 999));

        return app(EmployeeRegistry::class)->register(self::body($department, $position, $overrides), '01KB0USR000000000000000001');
    }

    /**
     * A valid registration body.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function body(DepartmentRecord $department, PositionRecord $position, array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Maria',
            'middle_name' => 'Santos',
            'surname' => 'Dela Cruz',
            'suffix' => null,
            'sex' => 'female',
            'birthdate' => '1995-03-14',
            'civil_status' => 'single',
            'dependents' => 0,
            'mobile' => '09171234567',
            'personal_email' => 'maria.example@example.test',
            'street' => '12 Sampaguita St.',
            'barangay' => 'San Isidro',
            'city' => 'Quezon City',
            'province' => 'Metro Manila',
            'zip_code' => '1100',
            'sss' => '34-5678901-2',
            'tin' => '123-456-789',
            'philhealth' => '12-345678901-2',
            'pagibig' => '1234-5678-9012',
            'department_id' => $department->ulid,
            'position_id' => $position->ulid,
            'employment_status' => 'regular',
            'date_hired' => '2026-01-05',
            'basic_rate_centavos' => 12_500,
            'honorarium_rate_centavos' => 0,
            'other_rate_centavos' => 0,
            'default_basic_hours_x100' => 8_800,
            'payroll_group' => 'SEMI_MONTHLY',
            'bank_name' => 'Example Bank',
            'bank_account' => '0012-3456-7890',
            'emergency_name' => 'Jose Dela Cruz',
            'emergency_relationship' => 'Father',
            'emergency_phone' => '09181234567',
        ], $overrides);
    }
}
