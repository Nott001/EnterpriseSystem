<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Employees\Contracts\EmployeeExportRows;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;

// Spec 11 additions to the Employees contracts (ADR 035 items 7, 9, 11 and 15).

beforeEach(function (): void {
    $this->maria = EmployeeFixtures::employee(['date_hired' => '2026-01-05']);
    $this->jose = EmployeeFixtures::employee(['first_name' => 'Jose', 'surname' => 'Reyes', 'middle_name' => null, 'sss' => null, 'tin' => null, 'date_hired' => '2026-02-01']);
    DB::table('hr_employees')->where('id', $this->maria->id)->update(['status' => 'separated', 'date_separated' => '2026-03-15', 'separation_reason' => 'Resigned']);
    $this->directory = app(EmployeeDirectory::class);
});

it('gives the roster for headcount, without anonymized employees', function (): void {
    DB::table('hr_employees')->insert(array_merge((array) DB::table('hr_employees')->where('id', $this->jose->id)->first(), [
        'id' => null, 'ulid' => '01KB0EMP0000000000000000AN', 'employee_no' => 'EMP-2026-0099', 'status' => 'anonymized', 'sss_bidx' => null, 'tin_bidx' => null,
    ]));
    $roster = $this->directory->roster();

    expect($roster)->toHaveCount(2)
        ->and($roster[0])->toBe([
            'ulid' => $this->maria->ulid, 'department_ulid' => $this->maria->department->ulid, 'employment_status' => $this->maria->employment_status,
            'status' => 'separated', 'date_hired' => '2026-01-05', 'date_separated' => '2026-03-15',
        ])->and($roster[1]['date_separated'])->toBeNull();
});

it('pages the Employee List report with directory fields only', function (): void {
    $all = $this->directory->report([], [['field' => 'employee_no', 'dir' => 'desc']], 1, 1);
    expect($all['total'])->toBe(2)->and($all['rows'])->toHaveCount(1)
        ->and($all['rows'][0])->toMatchArray(['employee_no' => 'EMP-2026-0002', 'display_name' => 'Reyes, Jose', 'status' => 'active'])
        ->and(array_keys($all['rows'][0]))->toBe(['id', 'employee_no', 'display_name', 'department', 'position', 'status', 'employment_status', 'date_hired', 'city', 'province'])
        ->and($this->directory->report(['status' => 'separated'], [], 1, 25)['total'])->toBe(1)
        ->and($this->directory->report(['gov_id' => '123-456-789'], [], 1, 25)['total'])->toBe(2);
});

it('masks government IDs unless revealed', function (): void {
    $masked = $this->directory->governmentIds([$this->maria->ulid, $this->jose->ulid, '01KB0EMP000000000000000099'], false);
    expect(array_keys($masked))->toBe([$this->maria->ulid, $this->jose->ulid])
        ->and($masked[$this->maria->ulid]['sss'])->toBe('•••• 9012')
        ->and($masked[$this->jose->ulid]['sss'])->toBeNull()
        ->and($this->directory->governmentIds([$this->maria->ulid], true)[$this->maria->ulid]['tin'])->toBe('123-456-789');
});

it('exports directory rows with the reveal rules of ADR 028 item 12', function (): void {
    $rows = app(EmployeeExportRows::class);

    expect($rows->revealPermissions('surname'))->toBe([])
        ->and($rows->revealPermissions('tin'))->toBe(['employees.read_sensitive', 'employees.read_pay_ids'])
        ->and($rows->revealPermissions('birthdate'))->toBe(['employees.read_sensitive'])
        ->and($rows->count(['status' => 'active'], false))->toBe(1)
        ->and(iterator_to_array($rows->rows([], ['employee_no', 'surname', 'tin'], false), false))->toBe([
            ['EMP-2026-0001', $this->maria->surname, '123-456-789'],
            ['EMP-2026-0002', 'Reyes', ''],
        ]);
});
