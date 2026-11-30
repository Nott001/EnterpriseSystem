<?php

declare(strict_types=1);

use Tests\Support\SignsIn;

uses(SignsIn::class);

it('lists the eleven roles with their permissions', function (): void {
    $this->signInAs(['AUDITOR']);

    $response = $this->getJson('/api/v1/roles')->assertOk();

    $roles = collect($response->json('data'))->keyBy('code');
    expect($roles)->toHaveCount(11)
        ->and(array_keys($response->json('data.0')))->toBe(['code', 'name', 'is_privileged', 'requires_mfa', 'permissions'])
        ->and($roles['IT_ADMIN']['is_privileged'])->toBeTrue()
        ->and($roles['IT_ADMIN']['requires_mfa'])->toBeTrue()
        ->and($roles['CASHIER']['requires_mfa'])->toBeFalse()
        ->and($roles['CASHIER']['permissions'])->toBe(['pos.sell', 'self.payslips', 'self.profile'])
        ->and($roles['SUPER_ADMIN']['permissions'])->toContain('users.grant_privileged');
});

it('needs users.read', function (): void {
    $this->signInAs(['HR']);

    $this->getJson('/api/v1/roles')->assertForbidden();
});
