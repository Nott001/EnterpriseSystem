<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Tests\Support\SignsIn;

uses(SignsIn::class);

beforeEach(function (): void {
    $this->employee = EmployeeFixtures::employee();
    $this->signInAs(['HR']);
    $this->etag = $this->getJson('/api/v1/employees/'.$this->employee->ulid)->headers->get('ETag');
});

it('updates with If-Match, audits only what changed and returns a new ETag', function (): void {
    $response = $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['city' => 'Pasig', 'basic_rate_centavos' => 13_000], ['If-Match' => $this->etag])
        ->assertOk()->assertJsonPath('data.city', 'Pasig');
    expect($response->headers->get('ETag'))->not->toBe($this->etag);

    $changes = json_decode((string) DB::table('aud_logs')->where('action', 'employee.updated')->value('changes'), true);
    expect($changes)->toEqual(['before' => ['city' => 'Quezon City', 'basic_rate_centavos' => 12_500], 'after' => ['city' => 'Pasig', 'basic_rate_centavos' => 13_000]]);
});

it('gives 412 to the second of two edits made from the same read', function (): void {
    $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['city' => 'Pasig'], ['If-Match' => $this->etag])->assertOk();

    $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['city' => 'Makati'], ['If-Match' => $this->etag])
        ->assertStatus(412)->assertJsonPath('code', 'ETAG_MISMATCH');
    $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['city' => 'Makati'])->assertStatus(428);
});

it('leaves every ciphertext untouched when the PATCH carries no sensitive keys', function (): void {
    $columns = ['birthdate_enc', 'contact_enc', 'sss_enc', 'sss_bidx', 'tin_enc', 'tin_bidx', 'philhealth_enc', 'pagibig_enc', 'bank_account_enc', 'emergency_enc', 'education_enc'];
    $before = (array) DB::table('hr_employees')->where('ulid', $this->employee->ulid)->first($columns);

    $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['surname' => 'Reyes'], ['If-Match' => $this->etag])->assertOk();

    expect((array) DB::table('hr_employees')->where('ulid', $this->employee->ulid)->first($columns))->toBe($before);
});

it('changes one grouped field without losing the others, and clears an optional one with null', function (): void {
    $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['mobile' => '09991112222', 'bank_account' => null], ['If-Match' => $this->etag])
        ->assertOk()->assertJsonPath('data.sensitive.bank_account', ['set' => false, 'hint' => null]);
    $this->satisfyReauth();

    $this->postJson('/api/v1/employees/'.$this->employee->ulid.'/reveal', ['fields' => ['mobile', 'street']])
        ->assertExactJson(['data' => ['mobile' => '09991112222', 'street' => '12 Sampaguita St.']]);
});

it('refuses to clear a required field or change the employee number', function (): void {
    $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['surname' => null], ['If-Match' => $this->etag])->assertStatus(422);
    $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['birthdate' => null], ['If-Match' => $this->etag])->assertStatus(422);
    $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['employee_no' => 'X-1'], ['If-Match' => $this->etag])->assertStatus(422);
});

it('keeps an inactive department on an employee but refuses it as a new assignment', function (): void {
    DB::table('hr_departments')->where('id', $this->employee->department_id)->update(['active' => false]);
    $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['city' => 'Pasig'], ['If-Match' => $this->etag])->assertOk();

    $other = EmployeeFixtures::department('OLD', 'Old', active: false);
    $etag = $this->getJson('/api/v1/employees/'.$this->employee->ulid)->headers->get('ETag');
    $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['department_id' => $other->ulid], ['If-Match' => $etag])
        ->assertStatus(422)->assertJsonPath('errors.department_id.0', 'Choose an active department.');
});

it('refuses changing the SSS to one another employee has', function (): void {
    EmployeeFixtures::employee(['sss' => '11-1111111-1', 'tin' => null]);

    $this->patchJson('/api/v1/employees/'.$this->employee->ulid, ['sss' => '1111111111'], ['If-Match' => $this->etag])
        ->assertStatus(409)->assertJsonPath('errors.sss.0', 'Another employee already has this SSS number.');
});
