<?php

declare(strict_types=1);

use Modules\Identity\Http\UserPresenter;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('presents a user without secrets or internal IDs', function (): void {
    $user = $this->makeUser(['HR', 'EMPLOYEE'], ['username' => 'ana.cruz', 'display_name' => 'Ana Cruz', 'email' => 'ana@example.test']);
    app(MfaRepository::class)->saveSecret($user->id, 'JBSWY3DPEHPK3PXP');
    app(MfaRepository::class)->confirm($user->id, 1);

    $data = app(UserPresenter::class)->present($user->refresh());

    expect(array_keys($data))->toBe(['id', 'type', 'username', 'display_name', 'email', 'status', 'roles', 'mfa_enrolled',
        'must_change_password', 'locked_until', 'last_login_at', 'employee_id', 'created_at', 'updated_at'])
        ->and($data['id'])->toBe($user->ulid)
        ->and($data['type'])->toBe('user')
        ->and($data['email'])->toBe('ana@example.test')
        ->and($data['roles'])->toBe([['code' => 'EMPLOYEE', 'name' => 'Employee'], ['code' => 'HR', 'name' => 'HR Officer']])
        ->and($data['mfa_enrolled'])->toBeTrue()
        ->and($data['created_at'])->toMatch('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/')
        ->and(json_encode($data))->not->toContain('argon2')->not->toContain('"'.$user->id.'"');
});
