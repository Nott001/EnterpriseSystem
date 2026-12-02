<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Identity\Tests\Feature\Users\Support\FakeEmployeeLookup;
use Modules\Identity\Tests\Feature\Users\Support\Fixtures;
use Modules\Identity\Tests\Feature\Users\Support\RecordingPasswordResetLinks;
use Tests\Support\SignsIn;

uses(SignsIn::class);

const EMPLOYEE_A = '01KB0EMP000000000000000001';
const EMPLOYEE_B = '01KB0EMP000000000000000002';
const EMPLOYEE_UNKNOWN = '01KB0EMP00000000000000000Z';

beforeEach(function (): void {
    RecordingPasswordResetLinks::install();
});

it('links a new account to an employee and returns employee_id', function (): void {
    FakeEmployeeLookup::install();
    $this->signInAs(['IT_ADMIN']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['employee_id' => EMPLOYEE_A, 'reason' => 'New cashier account']))
        ->assertCreated()
        ->assertJsonPath('data.employee_id', EMPLOYEE_A);

    $user = app(UserRepository::class)->findByUsername('ana.cruz');
    expect($user?->employee_ulid)->toBe(EMPLOYEE_A);
    $changes = json_decode((string) DB::table('aud_logs')->where('action', 'user.created')->value('changes'), true);
    expect($changes['after']['employee_id'])->toBe(EMPLOYEE_A);
});

it('refuses an unknown employee with a field error', function (): void {
    FakeEmployeeLookup::install();
    $this->signInAs(['IT_ADMIN']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['employee_id' => EMPLOYEE_UNKNOWN, 'reason' => 'New cashier account']))
        ->assertStatus(422)
        ->assertJsonPath('code', 'EMPLOYEE_NOT_FOUND')
        ->assertJsonPath('errors.employee_id.0', 'Choose an employee from the list.');
});

it('refuses a second account for the same employee', function (): void {
    FakeEmployeeLookup::install();
    $this->signInAs(['IT_ADMIN']);
    $this->postJson('/api/v1/users', Fixtures::newUserBody(['employee_id' => EMPLOYEE_A, 'reason' => 'New cashier account']))->assertCreated();

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['username' => 'other.user', 'email' => 'other@example.test', 'employee_id' => EMPLOYEE_A, 'reason' => 'Second account']))
        ->assertStatus(409)
        ->assertJsonPath('code', 'EMPLOYEE_ALREADY_LINKED')
        ->assertJsonPath('errors.employee_id.0', 'This employee already has a user account.');
});

it('refuses a link while no employee lookup is available', function (): void {
    FakeEmployeeLookup::install(available: false);
    $this->signInAs(['IT_ADMIN']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['employee_id' => EMPLOYEE_A, 'reason' => 'New cashier account']))
        ->assertStatus(422)
        ->assertJsonPath('code', 'EMPLOYEE_NOT_FOUND');
});

it('changes and clears the link on update, audited', function (): void {
    FakeEmployeeLookup::install();
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER']);

    $this->withHeader('If-Match', '"'.$user->ulid.':1"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['employee_id' => EMPLOYEE_B, 'reason' => 'Wrong employee linked'])
        ->assertOk()
        ->assertJsonPath('data.employee_id', EMPLOYEE_B);
    $this->withHeader('If-Match', '"'.$user->ulid.':2"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['employee_id' => null, 'reason' => 'Employee left'])
        ->assertOk()
        ->assertJsonPath('data.employee_id', null);

    $rows = DB::table('aud_logs')->where('action', 'user.updated')->where('subject_ulid', $user->ulid)->orderBy('id')->pluck('changes');
    expect(DB::table('aud_logs')->where('action', 'user.updated')->where('subject_ulid', $user->ulid)->orderBy('id')->pluck('reason')->all())
        ->toBe(['Wrong employee linked', 'Employee left'])
        ->and($rows)->toHaveCount(2)
        ->and(json_decode((string) $rows[0], true)['after']['employee_id'])->toBe(EMPLOYEE_B)
        ->and(json_decode((string) $rows[1], true)['after']['employee_id'])->toBeNull();
});

it('refuses linking on update to an employee who has another account', function (): void {
    FakeEmployeeLookup::install();
    $this->signInAs(['IT_ADMIN']);
    $linked = $this->makeUser(['CASHIER']);
    DB::table('iam_users')->where('id', $linked->id)->update(['employee_ulid' => EMPLOYEE_A]);
    $user = $this->makeUser(['CASHIER']);

    $this->withHeader('If-Match', '"'.$user->ulid.':1"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['employee_id' => EMPLOYEE_A, 'reason' => 'Relink'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'EMPLOYEE_ALREADY_LINKED');
});

it('needs a reason to set or change the link (ADR 034 item 2)', function (): void {
    FakeEmployeeLookup::install();
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['employee_id' => EMPLOYEE_A]))
        ->assertStatus(422)
        ->assertJsonPath('errors.reason.0', 'Give a reason for linking this account to an employee.');
    $this->withHeader('If-Match', '"'.$user->ulid.':1"')
        ->patchJson('/api/v1/users/'.$user->ulid, ['employee_id' => EMPLOYEE_B, 'reason' => '  '])
        ->assertStatus(422)
        ->assertJsonPath('errors.reason.0', 'Give a reason for linking this account to an employee.');

    expect(DB::table('iam_users')->where('id', $user->id)->value('employee_ulid'))->toBeNull();
});

it('refuses to let a user link or unlink their own account (ADR 034 item 2)', function (?string $target): void {
    FakeEmployeeLookup::install();
    $me = $this->signInAs(['SUPER_ADMIN']);
    DB::table('iam_users')->where('id', $me->id)->update(['employee_ulid' => EMPLOYEE_B]);

    $this->withHeader('If-Match', '"'.$me->ulid.':1"')
        ->patchJson('/api/v1/users/'.$me->ulid, ['employee_id' => $target, 'reason' => 'Payslips'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'USER_SELF_MODIFICATION');

    expect(DB::table('iam_users')->where('id', $me->id)->value('employee_ulid'))->toBe(EMPLOYEE_B);
})->with(['another employee' => [EMPLOYEE_A], 'unlink' => [null]]);

it('still lets a user change their own display name without touching the link', function (): void {
    $me = $this->signInAs(['SUPER_ADMIN']);

    $this->withHeader('If-Match', '"'.$me->ulid.':1"')
        ->patchJson('/api/v1/users/'.$me->ulid, ['display_name' => 'Renamed'])
        ->assertOk();
});
