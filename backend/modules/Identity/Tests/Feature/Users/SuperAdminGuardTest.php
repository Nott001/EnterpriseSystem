<?php

declare(strict_types=1);

use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Identity\Tests\Feature\Account\Support\Mfa;
use Modules\Identity\Tests\Feature\Users\Support\Fixtures;
use Modules\Identity\Tests\Feature\Users\Support\RecordingPasswordResetLinks;
use Tests\Support\SignsIn;

// Review Focus 3: AC-06 keeps one to three active Super Admins, whichever action is tried.

uses(SignsIn::class);

pest()->group('control:AC-06');

beforeEach(fn () => RecordingPasswordResetLinks::install());

it('refuses to remove the role from the only active Super Admin', function (): void {
    $only = $this->makeUser(['SUPER_ADMIN']);
    $this->signInAs(['IT_ADMIN']);
    $this->satisfyReauth();

    $this->putJson('/api/v1/users/'.$only->ulid.'/roles', ['roles' => ['EMPLOYEE'], 'reason' => 'Rotation'])
        ->assertStatus(422)->assertJsonPath('code', 'SUPER_ADMIN_LIMIT');
    expect(Fixtures::roleCodesOf($only->id))->toBe(['SUPER_ADMIN']);
});

it('refuses to disable the only active Super Admin', function (): void {
    $only = $this->makeUser(['SUPER_ADMIN']);
    $this->signInAs(['IT_ADMIN']);

    $this->postJson('/api/v1/users/'.$only->ulid.'/disable', ['reason' => 'Left'])
        ->assertStatus(422)->assertJsonPath('code', 'SUPER_ADMIN_LIMIT');
    expect($only->refresh()->status)->toBe('active');
});

it('stops the only Super Admin resetting their own MFA as a self-modification first', function (): void {
    $only = $this->signInAs(['SUPER_ADMIN']);
    Mfa::enrol($only);
    $this->satisfyReauth();

    $this->postJson('/api/v1/users/'.$only->ulid.'/reset-mfa', ['reason' => 'Lost phone'])
        ->assertStatus(422)->assertJsonPath('code', 'USER_SELF_MODIFICATION');
});

it('refuses a fourth active Super Admin by role change, creation or enabling', function (): void {
    $this->makeUser(['SUPER_ADMIN']);
    $this->makeUser(['SUPER_ADMIN']);
    $this->signInAs(['SUPER_ADMIN']);
    $this->satisfyReauth();
    $candidate = $this->makeUser(['EMPLOYEE']);
    $disabled = $this->makeUser(['SUPER_ADMIN'], ['status' => 'disabled']);

    $this->putJson('/api/v1/users/'.$candidate->ulid.'/roles', ['roles' => ['SUPER_ADMIN'], 'reason' => 'Cover'])
        ->assertStatus(422)->assertJsonPath('code', 'SUPER_ADMIN_LIMIT');
    $this->postJson('/api/v1/users', Fixtures::newUserBody(['roles' => ['SUPER_ADMIN'], 'reason' => 'Cover']))
        ->assertStatus(422)->assertJsonPath('code', 'SUPER_ADMIN_LIMIT');
    $this->postJson('/api/v1/users/'.$disabled->ulid.'/enable')
        ->assertStatus(422)->assertJsonPath('code', 'SUPER_ADMIN_LIMIT');

    expect(app(UserRepository::class)->activeSuperAdminCount())->toBe(3)
        ->and(app(UserRepository::class)->findByUsername('ana.cruz'))->toBeNull();
});

it('allows a disabled Super Admin to be created when three are active', function (): void {
    $this->makeUser(['SUPER_ADMIN']);
    $this->makeUser(['SUPER_ADMIN']);
    $this->signInAs(['SUPER_ADMIN']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['roles' => ['SUPER_ADMIN'], 'reason' => 'Standby', 'status' => 'disabled']))
        ->assertCreated()->assertJsonPath('data.status', 'disabled');
});

it('allows removing a Super Admin while another stays active', function (): void {
    $target = $this->makeUser(['SUPER_ADMIN']);
    $this->signInAs(['SUPER_ADMIN']);
    $this->satisfyReauth();

    $this->putJson('/api/v1/users/'.$target->ulid.'/roles', ['roles' => ['EMPLOYEE'], 'reason' => 'Rotation'])->assertOk();
    expect(app(UserRepository::class)->activeSuperAdminCount())->toBe(1);
});
