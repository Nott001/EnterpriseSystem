<?php

declare(strict_types=1);

use Modules\Audit\Contracts\ActorDirectory;
use Modules\Identity\Contracts\AccountSecurity;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

beforeEach(fn () => $this->setUpAuth());

it('summarises MFA, the previous sign-in and the active sessions', function (): void {
    $user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();
    $this->send('POST', '/api/v1/auth/logout')->assertNoContent();
    $this->clock->advance('+1 hour');
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();

    $summary = app(AccountSecurity::class)->summary($user->ulid);

    expect($summary?->mfaEnrolled)->toBeFalse()
        ->and($summary?->mfaRequired)->toBeFalse()
        ->and($summary?->previousLoginAt?->format(DATE_ATOM))->toBe('2026-12-01T00:00:00+00:00')
        ->and($summary?->activeSessions)->toBeGreaterThanOrEqual(1);
});

it('returns null for an unknown user and lists the seeded MFA roles as locked', function (): void {
    expect(app(AccountSecurity::class)->summary('01JD5Z8Q3N4M6P7R8S9T0V1W2X'))->toBeNull()
        ->and(app(AccountSecurity::class)->lockedMfaRoles())->toEqualCanonicalizing(
            ['SUPER_ADMIN', 'ADMIN', 'HR', 'PAYROLL_OFFICER', 'PAYROLL_APPROVER', 'IT_ADMIN', 'AUDITOR', 'DPO'],
        );
});

it('lets the audit module find names and usernames through the adapter', function (): void {
    $user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz', 'display_name' => 'Ana Cruz']);
    $directory = app(ActorDirectory::class);

    expect($directory->displayNames([$user->ulid]))->toBe([$user->ulid => 'Ana Cruz'])
        ->and($directory->ulidForUsername('Ana.Cruz'))->toBe($user->ulid)
        ->and($directory->ulidForUsername('nobody'))->toBeNull();
});
