<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:CRY-03');

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-03-02T01:00:00Z')));
    $this->department = EmployeeFixtures::department();
    $this->position = EmployeeFixtures::position($this->department);
});

function idempotency(): array
{
    return ['Idempotency-Key' => (string) Str::uuid()];
}

function registerBody(array $overrides = []): array
{
    return EmployeeFixtures::body(test()->department, test()->position, $overrides);
}

it('issues EMP-2026-0001 then EMP-2026-0002 and audits the creation', function (): void {
    $hr = $this->signInAs(['HR']);

    $first = $this->postJson('/api/v1/employees', registerBody(), idempotency())
        ->assertCreated()
        ->assertJsonPath('data.employee_no', 'EMP-2026-0001')
        ->assertJsonPath('data.display_name', 'Dela Cruz, Maria S.')
        ->assertJsonPath('data.sensitive.tin', ['set' => true, 'hint' => '•••• 6789'])
        ->assertJsonPath('data.sensitive.birthdate', ['set' => true, 'hint' => null])
        ->assertJsonPath('data.pay.basic_rate_centavos', 12_500);
    $first->assertHeader('Location', '/api/v1/employees/'.$first->json('data.id'));
    expect($first->headers->get('ETag'))->not->toBeNull();

    $this->postJson('/api/v1/employees', registerBody(['sss' => null, 'tin' => null]), idempotency())
        ->assertCreated()->assertJsonPath('data.employee_no', 'EMP-2026-0002');

    $audit = DB::table('aud_logs')->where('action', 'employee.created')->where('subject_ulid', $first->json('data.id'))->first();
    expect($audit)->not->toBeNull()->and($audit->actor_user_ulid)->toBe($hr->ulid);
    $changes = json_decode((string) $audit->changes, true);
    expect($changes['after']['tin'])->toBe('[REDACTED]')
        ->and($changes['after']['first_name'])->toBe('[REDACTED]')
        ->and($changes['after']['basic_rate_centavos'])->toBe(12_500);
});

it('numbers by the company year: 31 Dec 23:59 Manila is still the old year, then the sequence restarts', function (): void {
    $clock = new FrozenClock(new DateTimeImmutable('2026-12-31T15:59:59Z'));
    $this->app->instance(Clock::class, $clock);
    $this->signInAs(['HR']);
    $this->postJson('/api/v1/employees', registerBody(['date_hired' => '2026-12-01', 'sss' => null, 'tin' => null]), idempotency())
        ->assertCreated()->assertJsonPath('data.employee_no', 'EMP-2026-0001');

    $clock->advance('+1 second');
    $this->postJson('/api/v1/employees', registerBody(['date_hired' => '2026-12-01', 'sss' => null, 'tin' => null]), idempotency())
        ->assertCreated()->assertJsonPath('data.employee_no', 'EMP-2027-0001');
});

it('follows the number pattern setting', function (): void {
    DB::table('sys_settings')->updateOrInsert(['group' => 'employees', 'key' => 'number_pattern'], ['value' => json_encode('HR/{YY}/{seq:3}'), 'updated_at' => '2026-03-01 00:00:00.000000']);
    $this->signInAs(['HR']);

    $this->postJson('/api/v1/employees', registerBody(), idempotency())
        ->assertCreated()->assertJsonPath('data.employee_no', 'HR/26/001');
});

it('stores government IDs and the bank account as ciphertext and indexes SSS and TIN', function (): void {
    $this->signInAs(['HR']);
    $id = $this->postJson('/api/v1/employees', registerBody(), idempotency())->assertCreated()->json('data.id');

    $row = DB::table('hr_employees')->where('ulid', $id)->first();
    foreach (['sss_enc', 'tin_enc', 'philhealth_enc', 'pagibig_enc', 'bank_account_enc', 'birthdate_enc', 'contact_enc', 'emergency_enc'] as $column) {
        expect($row->{$column})->toBeString()
            ->and($row->{$column})->not->toContain('3456789012')
            ->and($row->{$column})->not->toContain('123456789')
            ->and($row->{$column})->not->toContain('1995');
    }
    expect($row->sss_bidx)->toHaveLength(64)->and($row->tin_bidx)->toHaveLength(64)
        ->and(Crypt::decryptString($row->tin_enc))->toBe('123456789');
});

it('rejects a malformed SSS with 422 EMPLOYEE_INVALID_GOV_ID on errors.sss', function (): void {
    $this->signInAs(['HR']);

    $this->postJson('/api/v1/employees', registerBody(['sss' => '12-345']), idempotency())
        ->assertStatus(422)
        ->assertJsonPath('code', 'EMPLOYEE_INVALID_GOV_ID')
        ->assertJsonPath('errors.sss.0', 'Enter the SSS number as ##-#######-# (10 digits).');
    expect(DB::table('hr_employees')->count())->toBe(0)
        ->and(DB::table('hr_employee_sequences')->value('last_seq'))->toBeNull();
});

it('refuses a TIN already held by another employee, with or without the branch code, naming only the field', function (): void {
    $this->signInAs(['HR']);
    $this->postJson('/api/v1/employees', registerBody(['tin' => '123-456-789', 'sss' => null]), idempotency())->assertCreated();

    $response = $this->postJson('/api/v1/employees', registerBody(['tin' => '123456789000', 'sss' => null, 'first_name' => 'Ana']), idempotency())
        ->assertStatus(409)
        ->assertJsonPath('code', 'EMPLOYEE_DUPLICATE_GOV_ID')
        ->assertJsonPath('errors.tin.0', 'Another employee already has this TIN.');
    expect((string) $response->getContent())->not->toContain('Maria')->not->toContain('EMP-2026');
});

it('refuses an underage hire, a position from another department and an inactive department', function (): void {
    $this->signInAs(['HR']);
    $other = EmployeeFixtures::department('FIN', 'Finance');
    $inactive = EmployeeFixtures::department('OLD', 'Old', active: false);
    $foreign = EmployeeFixtures::position($other, 'ACCT', 'Accountant');

    $this->postJson('/api/v1/employees', registerBody(['birthdate' => '2008-01-06', 'date_hired' => '2026-01-05']), idempotency())
        ->assertStatus(422)->assertJsonPath('code', 'EMPLOYEE_UNDERAGE')->assertJsonPath('errors.birthdate.0', 'The employee must be at least 18 on the hire date.');
    $this->postJson('/api/v1/employees', registerBody(['position_id' => $foreign->ulid]), idempotency())
        ->assertStatus(422)->assertJsonPath('errors.position_id.0', 'This position belongs to another department.');
    $this->postJson('/api/v1/employees', registerBody(['department_id' => $inactive->ulid, 'position_id' => EmployeeFixtures::position(null, 'ANY')->ulid]), idempotency())
        ->assertStatus(422)->assertJsonPath('errors.department_id.0', 'Choose an active department.');
});

it('validates names, rates, hours, the payroll group, dependents and dates', function (array $override, string $field): void {
    $this->signInAs(['HR']);

    $this->postJson('/api/v1/employees', registerBody($override), idempotency())
        ->assertStatus(422)->assertJsonValidationErrors([$field]);
})->with([
    'name digits' => [['first_name' => 'Mar1a'], 'first_name'],
    'name empty' => [['surname' => ''], 'surname'],
    'suffix long' => [['suffix' => 'Elevenchars'], 'suffix'],
    'rate negative' => [['basic_rate_centavos' => -1], 'basic_rate_centavos'],
    'rate above 1M pesos' => [['other_rate_centavos' => 100_000_001], 'other_rate_centavos'],
    'hours above 999.99' => [['default_basic_hours_x100' => 100_000], 'default_basic_hours_x100'],
    'unknown group' => [['payroll_group' => 'WEEKLY'], 'payroll_group'],
    'dependents 21' => [['dependents' => 21], 'dependents'],
    'birthdate 1899' => [['birthdate' => '1899-12-31'], 'birthdate'],
    'sex other' => [['sex' => 'x'], 'sex'],
    'unknown status' => [['employment_status' => 'intern'], 'employment_status'],
    'bad email' => [['personal_email' => 'not-an-email'], 'personal_email'],
]);

it('accepts the top of every bound', function (): void {
    $this->signInAs(['HR']);

    $this->postJson('/api/v1/employees', registerBody([
        'basic_rate_centavos' => 100_000_000, 'default_basic_hours_x100' => 99_999, 'dependents' => 20,
        'first_name' => "Ma. Ñiña-O'Brien",
    ]), idempotency())->assertCreated();
});

it('accepts the monthly payroll group (ADR 034 item 3)', function (): void {
    $this->signInAs(['HR']);

    $id = $this->postJson('/api/v1/employees', registerBody(['payroll_group' => 'MONTHLY']), idempotency())
        ->assertCreated()->json('data.id');

    expect(DB::table('hr_employees')->where('ulid', $id)->value('payroll_group'))->toBe('MONTHLY');
});

it('allows only employees.manage to register', function (string $role): void {
    $this->signInAs([$role]);

    $this->postJson('/api/v1/employees', registerBody(), idempotency())->assertForbidden();
})->with(['PAYROLL_OFFICER', 'IT_ADMIN', 'AUDITOR']);
