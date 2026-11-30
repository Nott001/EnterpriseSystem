<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Tests\Feature\Account\Support\SessionRows;
use Modules\Identity\Tests\Feature\Users\Support\Fixtures;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('needs a recent re-authentication', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $user = $this->makeUser(['CASHIER']);

    $this->putJson('/api/v1/users/'.$user->ulid.'/roles', ['roles' => ['SUPERVISOR']])
        ->assertUnauthorized()->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('refuses to change one\'s own roles', function (): void {
    $actor = $this->signInAs(['SUPER_ADMIN']);
    $this->satisfyReauth();

    $this->putJson('/api/v1/users/'.$actor->ulid.'/roles', ['roles' => ['SUPER_ADMIN', 'EMPLOYEE'], 'reason' => 'Mine'])
        ->assertStatus(422)->assertJsonPath('code', 'USER_SELF_MODIFICATION');
});

it('forbids an IT Admin to grant Payroll Approver', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $this->satisfyReauth();
    $user = $this->makeUser(['EMPLOYEE']);

    $this->putJson('/api/v1/users/'.$user->ulid.'/roles', ['roles' => ['PAYROLL_APPROVER'], 'reason' => 'Promotion'])
        ->assertStatus(422)->assertJsonPath('code', 'ROLE_GRANT_FORBIDDEN');
    expect(Fixtures::roleCodesOf($user->id))->toBe(['EMPLOYEE']);
});

it('changes roles, audits before and after, and ends the target\'s sessions', function (): void {
    config(['session.driver' => 'database']);
    $this->signInAs(['IT_ADMIN']);
    $this->satisfyReauth();
    $user = $this->makeUser(['CASHIER']);
    SessionRows::signedIn($user);

    $this->putJson('/api/v1/users/'.$user->ulid.'/roles', ['roles' => ['SUPERVISOR', 'EMPLOYEE']])
        ->assertOk()
        ->assertJsonPath('data.roles', [['code' => 'EMPLOYEE', 'name' => 'Employee'], ['code' => 'SUPERVISOR', 'name' => 'Store Supervisor']]);

    $row = DB::table('aud_logs')->where('action', 'user.roles_changed')->first();
    expect(Fixtures::roleCodesOf($user->id))->toBe(['EMPLOYEE', 'SUPERVISOR'])
        ->and(SessionRows::idsOf($user))->toBe([])
        ->and($row->subject_ulid)->toBe($user->ulid)
        ->and(json_decode((string) $row->changes, true))->toBe(['after' => ['roles' => ['EMPLOYEE', 'SUPERVISOR']], 'before' => ['roles' => ['CASHIER']]]);
});

it('lets a Super Admin grant a privileged role with a reason', function (): void {
    $this->signInAs(['SUPER_ADMIN']);
    $this->satisfyReauth();
    $user = $this->makeUser(['EMPLOYEE']);

    $this->putJson('/api/v1/users/'.$user->ulid.'/roles', ['roles' => ['AUDITOR']])
        ->assertStatus(422)->assertJsonValidationErrors(['reason']);
    $this->putJson('/api/v1/users/'.$user->ulid.'/roles', ['roles' => ['AUDITOR'], 'reason' => 'Annual audit'])->assertOk();

    expect(Fixtures::roleCodesOf($user->id))->toBe(['AUDITOR'])
        ->and(DB::table('iam_user_roles')->where('user_id', $user->id)->value('reason'))->toBe('Annual audit')
        ->and(DB::table('aud_logs')->where('action', 'user.roles_changed')->value('reason'))->toBe('Annual audit');
});

it('needs at least one known role', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $this->satisfyReauth();
    $user = $this->makeUser(['EMPLOYEE']);

    $this->putJson('/api/v1/users/'.$user->ulid.'/roles', ['roles' => []])->assertStatus(422)->assertJsonValidationErrors(['roles']);
    $this->putJson('/api/v1/users/'.$user->ulid.'/roles', ['roles' => ['NOPE']])->assertStatus(422)->assertJsonValidationErrors(['roles.0']);
});

it('needs users.manage', function (): void {
    $this->signInAs(['AUDITOR']);
    $this->satisfyReauth();
    $user = $this->makeUser(['EMPLOYEE']);

    $this->putJson('/api/v1/users/'.$user->ulid.'/roles', ['roles' => ['CASHIER']])->assertForbidden();
});

it('bumps the version and sends the new ETag', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $this->satisfyReauth();
    $user = $this->makeUser(['CASHIER']);

    $this->putJson('/api/v1/users/'.$user->ulid.'/roles', ['roles' => ['SUPERVISOR']])
        ->assertOk()
        ->assertHeader('ETag', '"'.$user->ulid.':2"')
        ->assertJsonPath('meta.etag', '"'.$user->ulid.':2"');
});
