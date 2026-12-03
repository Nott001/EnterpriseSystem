<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Tests\Support\SignsIn;

uses(SignsIn::class);

beforeEach(function (): void {
    $this->maria = EmployeeFixtures::employee();
    $this->jose = EmployeeFixtures::employee(['first_name' => 'Jose', 'surname' => 'Reyes', 'sss' => '11-1111111-1', 'tin' => '222-333-444-000', 'city' => 'Pasig']);
    $this->ana = EmployeeFixtures::employee(['first_name' => 'Ana', 'surname' => 'Abad', 'sss' => null, 'tin' => null, 'employment_status' => 'probationary']);
});

function listed(string $query): array
{
    return array_column(test()->getJson('/api/v1/employees'.$query)->assertOk()->json('data'), 'employee_no');
}

it('lists the full summary to HR, sorted by surname, with an account flag', function (): void {
    $account = $this->makeUser(['EMPLOYEE']);
    DB::table('iam_users')->where('id', $account->id)->update(['employee_ulid' => $this->jose->ulid]);
    $this->signInAs(['HR']);

    $response = $this->getJson('/api/v1/employees')->assertOk()->assertJsonPath('meta.page.total', 3);
    expect(array_column($response->json('data'), 'display_name'))->toBe(['Abad, Ana S.', 'Dela Cruz, Maria S.', 'Reyes, Jose S.'])
        ->and(array_keys($response->json('data.0')))->toBe(['id', 'employee_no', 'display_name', 'department', 'position', 'employment_status', 'status', 'date_hired', 'has_photo', 'has_account', 'account_user_id'])
        ->and($response->json('data.2.has_account'))->toBeTrue()
        ->and($response->json('data.0.department'))->toBe(['id' => $this->maria->department->ulid, 'code' => 'OPS', 'name' => 'Operations']);
});

it('searches by prefix on surname, first name and employee number', function (): void {
    $this->signInAs(['HR']);

    expect(listed('?filter[q]=rey'))->toBe(['EMP-2026-0002'])
        ->and(listed('?filter[q]=ana'))->toBe(['EMP-2026-0003'])
        ->and(listed('?filter[q]=EMP-2026-000'))->toHaveCount(3)
        ->and(listed('?filter[q]=eyes'))->toBe([])
        ->and(listed('?filter[q]=50%25'))->toBe([]);
});

it('finds an exact government ID for callers who may reveal it, and refuses the filter to others', function (): void {
    $this->signInAs(['PAYROLL_OFFICER']);
    expect(listed('?filter[gov_id]=222-333-444'))->toBe(['EMP-2026-0002'])
        ->and(listed('?filter[gov_id]=1111111111'))->toBe(['EMP-2026-0002'])
        ->and(listed('?filter[gov_id]=999999999'))->toBe([]);
});

it('refuses the government ID filter to an Administrator', function (): void {
    $this->signInAs(['ADMIN']);
    $this->getJson('/api/v1/employees?filter[gov_id]=222333444')->assertForbidden();
});

it('filters by status, employment status, department and city, and sorts', function (): void {
    $this->signInAs(['HR']);

    expect(listed('?filter[employment_status]=probationary'))->toBe(['EMP-2026-0003'])
        ->and(listed('?filter[city]=Pasig'))->toBe(['EMP-2026-0002'])
        ->and(listed('?filter[department]='.$this->maria->department->ulid))->toHaveCount(3)
        ->and(listed('?filter[status]=separated'))->toBe([])
        ->and(listed('?sort=-employee_no'))->toBe(['EMP-2026-0003', 'EMP-2026-0002', 'EMP-2026-0001']);
    $this->getJson('/api/v1/employees?filter[status]=gone')->assertStatus(400);
    $this->getJson('/api/v1/employees?sort=tin')->assertStatus(400);
});

it('refuses the list to roles without employee read permissions', function (): void {
    $this->signInAs(['CASHIER']);

    $this->getJson('/api/v1/employees')->assertForbidden();
});
