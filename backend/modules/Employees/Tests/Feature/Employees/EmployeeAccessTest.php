<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:AC-04', 'control:DATA-03');

beforeEach(function (): void {
    $this->employee = EmployeeFixtures::employee();
});

it('shows a Payroll Officer masked IDs and pay defaults, with only the pay IDs revealable', function (): void {
    $this->signInAs(['PAYROLL_OFFICER']);

    $response = $this->getJson('/api/v1/employees/'.$this->employee->ulid)->assertOk()
        ->assertJsonPath('data.sensitive.sss', ['set' => true, 'hint' => '•••• 9012'])
        ->assertJsonPath('data.sensitive.bank_account', ['set' => true, 'hint' => '•••• 7890'])
        ->assertJsonPath('data.sensitive.mobile', ['set' => true, 'hint' => null])
        ->assertJsonPath('data.sensitive.education_school', ['set' => false, 'hint' => null])
        ->assertJsonPath('data.revealable', ['sss', 'tin', 'philhealth', 'pagibig', 'bank_account'])
        ->assertJsonPath('data.pay.default_basic_hours_x100', 8_800);
    expect((string) $response->getContent())->not->toContain('3456789012')->not->toContain('1995-03-14')->not->toContain('0917');
});

it('needs re-auth to reveal, then returns formatted values and audits the field names only', function (): void {
    $officer = $this->signInAs(['PAYROLL_OFFICER']);
    $this->postJson('/api/v1/employees/'.$this->employee->ulid.'/reveal', ['fields' => ['tin']])
        ->assertStatus(401)->assertJsonPath('code', 'REAUTH_REQUIRED');

    $this->satisfyReauth();
    $this->postJson('/api/v1/employees/'.$this->employee->ulid.'/reveal', ['fields' => ['tin', 'sss']])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['data' => ['tin' => '123-456-789', 'sss' => '34-5678901-2']]);

    $row = DB::table('aud_logs')->where('action', 'employee.sensitive_revealed')->first();
    expect($row->actor_user_ulid)->toBe($officer->ulid)
        ->and(json_decode((string) $row->changes, true))->toEqual(['before' => [], 'after' => ['fields' => ['tin', 'sss']]]);
});

it('does not let a Payroll Officer reveal a birthdate', function (): void {
    $this->signInAs(['PAYROLL_OFFICER']);
    $this->satisfyReauth();

    $this->postJson('/api/v1/employees/'.$this->employee->ulid.'/reveal', ['fields' => ['tin', 'birthdate']])
        ->assertForbidden();
    expect(DB::table('aud_logs')->where('action', 'employee.sensitive_revealed')->count())->toBe(0);
});

it('lets HR reveal every sensitive field', function (): void {
    $this->signInAs(['HR']);
    $this->satisfyReauth();

    $this->postJson('/api/v1/employees/'.$this->employee->ulid.'/reveal', ['fields' => ['birthdate', 'mobile', 'emergency_name', 'dependents', 'civil_status']])
        ->assertOk()
        ->assertExactJson(['data' => ['birthdate' => '1995-03-14', 'mobile' => '09171234567', 'emergency_name' => 'Jose Dela Cruz', 'dependents' => 0, 'civil_status' => 'single']]);
});

it('refuses reveal to an Administrator', function (): void {
    $this->signInAs(['ADMIN']);
    $this->satisfyReauth();

    $this->postJson('/api/v1/employees/'.$this->employee->ulid.'/reveal', ['fields' => ['tin']])->assertForbidden();
});

it('answers 422 to an empty or non-sensitive field list', function (): void {
    $this->signInAs(['HR']);
    $this->satisfyReauth();
    $this->postJson('/api/v1/employees/'.$this->employee->ulid.'/reveal', ['fields' => ['first_name']])->assertStatus(422);
    $this->postJson('/api/v1/employees/'.$this->employee->ulid.'/reveal', ['fields' => []])->assertStatus(422);
});

it('gives an Administrator the record without anything revealable', function (): void {
    $this->signInAs(['ADMIN']);

    $this->getJson('/api/v1/employees/'.$this->employee->ulid)->assertOk()->assertJsonPath('data.revealable', []);
});

it('gives an IT Admin only id, employee_no and display_name in the list, whatever ?fields= asks', function (): void {
    $this->signInAs(['IT_ADMIN']);

    $item = $this->getJson('/api/v1/employees?fields=tin,basic_rate_centavos,department')->assertOk()->json('data.0');
    expect(array_keys($item))->toBe(['id', 'employee_no', 'display_name'])
        ->and($item['employee_no'])->toBe('EMP-2026-0001');
    $this->getJson('/api/v1/employees/'.$this->employee->ulid)->assertForbidden();
});

it('returns 404 for an unknown employee and for a malformed id', function (): void {
    $this->signInAs(['HR']);

    $this->getJson('/api/v1/employees/01KB0EMP000000000000000099')->assertNotFound();
    $this->getJson('/api/v1/employees/not-a-ulid')->assertNotFound();
});
