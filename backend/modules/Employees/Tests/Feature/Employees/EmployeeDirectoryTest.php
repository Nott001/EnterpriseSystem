<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Employees\Infrastructure\EmployeeLookupAdapter;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Identity\Contracts\EmployeeLookup;

beforeEach(function (): void {
    $this->maria = EmployeeFixtures::employee(['date_hired' => '2026-01-05']);
    $this->jose = EmployeeFixtures::employee(['first_name' => 'Jose', 'surname' => 'Reyes', 'middle_name' => null, 'suffix' => 'Jr.', 'sss' => null, 'tin' => null, 'date_hired' => '2026-02-01']);
});

it('finds and searches with directory fields only', function (): void {
    $directory = app(EmployeeDirectory::class);

    $found = $directory->find($this->jose->ulid);
    expect($found?->displayName)->toBe('Reyes Jr., Jose')
        ->and($found?->departmentName)->toBe('Operations')
        ->and($directory->find('01KB0EMP000000000000000099'))->toBeNull()
        ->and(array_map(fn ($s) => $s->employeeNo, $directory->search('re')))->toBe(['EMP-2026-0002'])
        ->and($directory->search('  '))->toBe([]);
});

it('gives pay defaults and who was employed on a date', function (): void {
    $directory = app(EmployeeDirectory::class);
    DB::table('hr_employees')->where('id', $this->maria->id)->update(['status' => 'separated', 'date_separated' => '2026-03-15', 'separation_reason' => 'Resigned']);

    expect($directory->payDefaults($this->maria->ulid)?->defaultBasicHoursX100)->toBe(8_800)
        ->and(array_map(fn ($s) => $s->employeeNo, $directory->activeInPayrollGroup('SEMI_MONTHLY', new DateTimeImmutable('2026-01-20'))))->toBe(['EMP-2026-0001'])
        ->and(array_map(fn ($s) => $s->employeeNo, $directory->activeInPayrollGroup('SEMI_MONTHLY', new DateTimeImmutable('2026-03-15'))))->toBe(['EMP-2026-0001', 'EMP-2026-0002'])
        ->and(array_map(fn ($s) => $s->employeeNo, $directory->activeInPayrollGroup('SEMI_MONTHLY', new DateTimeImmutable('2026-03-16'))))->toBe(['EMP-2026-0002']);
});

it('replaces Identity\'s null lookup', function (): void {
    $lookup = app(EmployeeLookup::class);

    expect($lookup)->toBeInstanceOf(EmployeeLookupAdapter::class)
        ->and($lookup->isAvailable())->toBeTrue()
        ->and($lookup->find($this->maria->ulid)?->employeeNo)->toBe('EMP-2026-0001')
        ->and($lookup->search('Dela')[0]->displayName)->toBe('Dela Cruz, Maria S.');
});
