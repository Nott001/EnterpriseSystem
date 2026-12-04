<?php

declare(strict_types=1);

use Modules\Identity\Http\UserPresenter;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:AC-04');

it('presents a user without secrets or internal IDs', function (): void {
    $user = $this->makeUser(['HR', 'EMPLOYEE'], ['username' => 'ana.cruz', 'display_name' => 'Ana Cruz', 'email' => 'ana@example.test']);
    app(MfaRepository::class)->saveSecret($user->id, 'JBSWY3DPEHPK3PXP');
    app(MfaRepository::class)->confirm($user->id, 1);

    $data = app(UserPresenter::class)->present($user->refresh());

    expect(array_keys($data))->toBe(['id', 'type', 'username', 'display_name', 'email', 'has_avatar', 'status', 'roles', 'mfa_enrolled', 'mfa_required',
        'must_change_password', 'locked_until', 'last_login_at', 'employee_id', 'created_at', 'updated_at'])
        ->and($data['id'])->toBe($user->ulid)
        ->and($data['type'])->toBe('user')
        ->and($data['email'])->toBe('ana@example.test')
        ->and($data['has_avatar'])->toBeFalse()
        ->and($data['roles'])->toBe([['code' => 'EMPLOYEE', 'name' => 'Employee'], ['code' => 'HR', 'name' => 'HR Officer']])
        ->and($data['mfa_enrolled'])->toBeTrue()
        ->and($data['mfa_required'])->toBeTrue()
        ->and($data['created_at'])->toMatch('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/')
        ->and(json_encode($data))->not->toContain('argon2')->not->toContain('"'.$user->id.'"');
});

it('reports MFA as not required when no role needs it', function (): void {
    $user = $this->makeUser(['EMPLOYEE', 'CASHIER']);

    expect(app(UserPresenter::class)->present($user)['mfa_required'])->toBeFalse();
});
