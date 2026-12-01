<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('creates a department, lists it and audits the creation', function (): void {
    $this->signInAs(['HR']);

    $id = $this->postJson('/api/v1/departments', ['code' => 'OPS', 'name' => 'Operations'])
        ->assertCreated()
        ->assertJsonPath('data.code', 'OPS')
        ->assertJsonPath('data.active', true)
        ->assertJsonPath('data.employee_count', 0)
        ->json('data.id');

    $this->getJson('/api/v1/departments')->assertOk()->assertJsonPath('data.0.id', $id);
    expect(DB::table('aud_logs')->where('action', 'department.created')->where('subject_ulid', $id)->exists())->toBeTrue();
});

it('refuses a duplicate or malformed code', function (): void {
    $this->signInAs(['HR']);
    EmployeeFixtures::department('OPS');

    $this->postJson('/api/v1/departments', ['code' => 'OPS', 'name' => 'Again'])
        ->assertStatus(409)->assertJsonPath('code', 'CONFLICT')->assertJsonPath('errors.code.0', 'Another department already uses this code.');
    $this->postJson('/api/v1/departments', ['code' => 'ops lower', 'name' => 'Bad'])->assertStatus(422)->assertJsonValidationErrors(['code']);
    $this->postJson('/api/v1/departments', ['code' => str_repeat('A', 17), 'name' => 'Long'])->assertStatus(422)->assertJsonValidationErrors(['code']);
});

it('renames and deactivates a department in use with If-Match, and gives 412 to a stale tag', function (): void {
    $this->signInAs(['HR']);
    $employee = EmployeeFixtures::employee();
    $url = '/api/v1/departments/'.$employee->department->ulid;
    $etag = $this->getJson('/api/v1/departments')->json('data.0.etag');

    $this->patchJson($url, ['name' => 'Store Operations', 'active' => false], ['If-Match' => $etag])
        ->assertOk()->assertJsonPath('data.active', false)->assertJsonPath('data.employee_count', 1);
    $this->patchJson($url, ['name' => 'Ops'], ['If-Match' => $etag])->assertStatus(412);
    $this->patchJson($url, ['name' => 'Ops'])->assertStatus(428);

    expect(DB::table('hr_employees')->where('id', $employee->id)->value('department_id'))->toBe($employee->department_id)
        ->and(json_decode((string) DB::table('aud_logs')->where('action', 'department.updated')->value('changes'), true))
        ->toEqual(['before' => ['name' => 'Operations', 'active' => true], 'after' => ['name' => 'Store Operations', 'active' => false]]);
});

it('creates a position under a department and filters positions by department', function (): void {
    $this->signInAs(['HR']);
    $ops = EmployeeFixtures::department('OPS');
    $fin = EmployeeFixtures::department('FIN', 'Finance');
    EmployeeFixtures::position($fin, 'ACCT', 'Accountant');

    $this->postJson('/api/v1/positions', ['code' => 'CLERK', 'title' => 'Clerk', 'department_id' => $ops->ulid])
        ->assertCreated()->assertJsonPath('data.department.code', 'OPS');
    $this->postJson('/api/v1/positions', ['code' => 'ANY', 'title' => 'Any department'])
        ->assertCreated()->assertJsonPath('data.department', null);

    expect(array_column($this->getJson('/api/v1/positions?filter[department]='.$ops->ulid)->json('data'), 'code'))->toBe(['CLERK'])
        ->and(array_column($this->getJson('/api/v1/positions?filter[active]=1')->json('data'), 'code'))->toBe(['ACCT', 'ANY', 'CLERK']);
});

it('refuses an inactive or unknown department for a new position', function (): void {
    $this->signInAs(['HR']);
    $old = EmployeeFixtures::department('OLD', 'Old', active: false);

    $this->postJson('/api/v1/positions', ['code' => 'X', 'title' => 'X', 'department_id' => $old->ulid])
        ->assertStatus(422)->assertJsonPath('errors.department_id.0', 'Choose an active department.');
    $this->postJson('/api/v1/positions', ['code' => 'X', 'title' => 'X', 'department_id' => '01KB0DEP000000000000000099'])
        ->assertStatus(422)->assertJsonPath('errors.department_id.0', 'Choose an active department.');
});

it('refuses moving a position held by employees to another department', function (): void {
    $this->signInAs(['HR']);
    $employee = EmployeeFixtures::employee();
    $fin = EmployeeFixtures::department('FIN', 'Finance');
    $etag = $this->getJson('/api/v1/positions')->json('data.0.etag');

    $this->patchJson('/api/v1/positions/'.$employee->position->ulid, ['department_id' => $fin->ulid], ['If-Match' => $etag])
        ->assertStatus(422)->assertJsonPath('errors.department_id.0', 'Employees in another department hold this position. Move them first.');
});

it('lets directory readers list but only employees.manage change', function (): void {
    EmployeeFixtures::department('OPS');
    $this->signInAs(['IT_ADMIN']);

    $this->getJson('/api/v1/departments')->assertOk();
    $this->getJson('/api/v1/positions')->assertOk();
    $this->postJson('/api/v1/departments', ['code' => 'NEW', 'name' => 'New'])->assertForbidden();
});
