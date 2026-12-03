<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\PermissionChecker;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:SESS-01');

it('reports nobody when signed out', function (): void {
    expect(app(CurrentUser::class)->identity())->toBeNull()
        ->and(app(ActorResolver::class)->currentUserUlid())->toBeNull()
        ->and(app(PermissionChecker::class)->allows('self.profile'))->toBeFalse();
});

it('exposes the signed-in user with the union of their role permissions', function (): void {
    $user = $this->signInAs(['HR']);

    $hrPermissions = DB::table('iam_role_permissions as rp')
        ->join('iam_roles as r', 'r.id', '=', 'rp.role_id')
        ->join('iam_permissions as p', 'p.id', '=', 'rp.permission_id')
        ->where('r.code', 'HR')->orderBy('p.code')->pluck('p.code')->all();

    $identity = app(CurrentUser::class)->identity();
    expect($identity?->ulid)->toBe($user->ulid)
        ->and($identity?->roles)->toBe(['HR'])
        ->and($identity?->permissions)->toBe($hrPermissions)
        ->and($identity?->terminalUlid)->toBeNull()
        ->and(app(ActorResolver::class)->currentRoles())->toBe(['HR'])
        ->and(app(PermissionChecker::class)->allows('employees.manage'))->toBeTrue()
        ->and(app(PermissionChecker::class)->allows('users.manage'))->toBeFalse();
});

it('treats a sign-in waiting for MFA as nobody', function (): void {
    $user = $this->signInAs(['ADMIN']);
    $this->signInPending($user, SessionStage::PendingMfa);

    expect(app(CurrentUser::class)->identity())->toBeNull()
        ->and(app(ActorResolver::class)->currentUserUlid())->toBeNull();
});

it('knows the user while a password change or MFA enrolment is due', function (SessionStage $stage): void {
    $user = $this->signInAs(['ADMIN']);
    $this->signInPending($user, $stage);

    expect(app(ActorResolver::class)->currentUserUlid())->toBe($user->ulid)
        ->and(app(CurrentUser::class)->identity()?->ulid)->toBe($user->ulid);
})->with([SessionStage::PasswordChange, SessionStage::MfaEnrollment]);

it('makes the permission middleware real: a role without the permission gets 403', function (): void {
    $this->signInAs(['CASHIER']);

    $this->getJson('/api/v1/_test/etag')->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
});

it('answers 401 on a permission route when signed out', function (): void {
    $this->getJson('/api/v1/_test/etag')->assertStatus(401);
});
