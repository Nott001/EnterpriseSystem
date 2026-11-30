<?php

declare(strict_types=1);

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('shows only the user\'s own security events, newest first', function (): void {
    $other = $this->makeUser(['EMPLOYEE']);
    $user = $this->makeUser(['EMPLOYEE']);
    $audit = app(AuditLogger::class); // recorded before signing in, so no row has an actor
    $audit->record('auth.login', new AuditSubject('user', $user->ulid));
    $audit->record('auth.login', new AuditSubject('user', $user->ulid), outcome: AuditOutcome::Failed);
    $audit->record('password.changed', new AuditSubject('user', $other->ulid));
    $audit->record('mfa.enrolled', new AuditSubject('user', $user->ulid));
    $audit->record('settings.updated', new AuditSubject('user', $user->ulid));
    $this->signInExisting($user);

    $response = $this->getJson('/api/v1/me/security-activity')->assertOk();

    expect(array_column($response->json('data'), 'action'))->toBe(['mfa.enrolled', 'auth.login', 'auth.login'])
        ->and($response->json('data.1.outcome'))->toBe('failed')
        ->and(array_keys($response->json('data.0')))->toBe(['action', 'outcome', 'occurred_at', 'ip'])
        ->and($response->json('data.0.occurred_at'))->toMatch('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/');
});

it('returns at most the newest 20 events', function (): void {
    $user = $this->signInAs(['EMPLOYEE']);
    for ($i = 0; $i < 22; $i++) {
        app(AuditLogger::class)->record('auth.login', new AuditSubject('user', $user->ulid));
    }

    expect($this->getJson('/api/v1/me/security-activity')->assertOk()->json('data'))->toHaveCount(20);
});

it('needs a signed-in user', function (): void {
    $this->getJson('/api/v1/me/security-activity')->assertUnauthorized();
});
