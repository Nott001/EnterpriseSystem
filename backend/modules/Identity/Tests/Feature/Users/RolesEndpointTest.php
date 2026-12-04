<?php

declare(strict_types=1);

use Tests\Support\SignsIn;

uses(SignsIn::class);

it('lists the six roles with their permissions (ADR 042)', function (): void {
    $this->signInAs(['ADMIN']);

    $response = $this->getJson('/api/v1/roles')->assertOk();

    $roles = collect($response->json('data'))->keyBy('code');
    expect($roles->keys()->reject(fn (string $code) => str_starts_with($code, 'TEST_'))->sort()->values()->all())
        ->toBe(['ACCOUNTING', 'ADMIN', 'CASHIER', 'EMPLOYEE', 'HR', 'SUPER_ADMIN'])
        ->and(array_keys($response->json('data.0')))->toBe(['code', 'name', 'is_privileged', 'requires_mfa', 'permissions'])
        ->and($roles['ADMIN']['is_privileged'])->toBeTrue()
        ->and($roles['ADMIN']['requires_mfa'])->toBeTrue()
        ->and($roles['CASHIER']['requires_mfa'])->toBeFalse()
        ->and($roles['CASHIER']['permissions'])->toBe(['pos.sell', 'self.payslips', 'self.profile'])
        ->and($roles['SUPER_ADMIN']['permissions'])->toContain('users.grant_privileged');
});

it('needs users.read', function (): void {
    $this->signInAs(['HR']);

    $this->getJson('/api/v1/roles')->assertForbidden();
});
