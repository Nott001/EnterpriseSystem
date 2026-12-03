<?php

declare(strict_types=1);

use Modules\Identity\Contracts\SessionTerminal;
use Modules\Identity\Contracts\SupervisorCredentials;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Modules\Shared\Application\Exceptions\Locked;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

pest()->group('control:AC-05');

beforeEach(function (): void {
    $this->setUpAuth();
    $this->supervisor = $this->makeUser(['SUPERVISOR'], ['username' => 'sup.reyes']);
    $this->check = app(SupervisorCredentials::class);
});

it('verifies a supervisor by username and password and returns their permissions (spec 09 §5)', function (): void {
    $verified = $this->check->verify('sup.reyes', self::TEST_PASSWORD, null, '10.0.0.1');

    expect($verified?->ulid)->toBe($this->supervisor->ulid)
        ->and($verified?->can('pos.authorize'))->toBeTrue();
    $rows = $this->auditRows('auth.supervisor_check');
    expect($rows)->toHaveCount(1)->and($rows[0]->outcome)->toBe('success')->and($rows[0]->subject_ulid)->toBe($this->supervisor->ulid);
});

it('needs a TOTP code when the supervisor has MFA, once per time step (ADR 030 item 3)', function (): void {
    $this->enrollMfa($this->supervisor);

    expect($this->check->verify('sup.reyes', self::TEST_PASSWORD, null, null))->toBeNull();
    $code = $this->totpNow();
    expect($this->check->verify('sup.reyes', self::TEST_PASSWORD, $code, null))->not->toBeNull()
        ->and($this->check->verify('sup.reyes', self::TEST_PASSWORD, $code, null))->toBeNull();
});

it('returns null for a wrong password, an unknown user or a disabled account, and audits the failure', function (): void {
    $disabled = $this->makeUser(['SUPERVISOR'], ['username' => 'sup.off', 'status' => 'disabled']);

    expect($this->check->verify('sup.reyes', 'wrong password here', null, null))->toBeNull()
        ->and($this->check->verify('nobody.here', self::TEST_PASSWORD, null, null))->toBeNull()
        ->and($this->check->verify('sup.off', self::TEST_PASSWORD, null, null))->toBeNull()
        ->and(collect($this->auditRows('auth.supervisor_check'))->pluck('outcome')->unique()->all())->toBe(['failed']);
});

it('counts failures toward the normal lockout (AUTH-04, ADR 030 item 4)', function (): void {
    for ($i = 0; $i < 5; $i++) {
        expect($this->check->verify('sup.reyes', 'wrong password here', null, null))->toBeNull();
    }

    // As at login, only the correct password learns about the lock.
    expect($this->check->verify('sup.reyes', 'wrong password here', null, null))->toBeNull()
        ->and(fn () => $this->check->verify('sup.reyes', self::TEST_PASSWORD, null, null))->toThrow(Locked::class);
});

it('binds the POS terminal to the session and shows it in /auth/me', function (): void {
    $this->login('sup.reyes', self::TEST_PASSWORD)->assertOk();
    $this->send('GET', '/api/v1/auth/me')->assertJsonPath('data.terminal', null);

    app(SessionTerminal::class)->bind('01KB0ZZZZZZZZZZZZZZZZZZZZZ');
    app('session.store')->save();
    $this->send('GET', '/api/v1/auth/me')->assertJsonPath('data.terminal.id', '01KB0ZZZZZZZZZZZZZZZZZZZZZ');

    $this->send('POST', '/api/v1/auth/logout')->assertNoContent();
    expect(app(SessionTerminal::class)->current())->toBeNull();
});
