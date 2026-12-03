<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

pest()->group('control:AUTH-04');

beforeEach(function (): void {
    $this->setUpAuth();
    $this->user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
});

function failFiveTimes(object $test): void
{
    for ($i = 0; $i < 5; $i++) {
        $test->login('ana.cruz', 'wrong password '.$i)->assertStatus(401);
    }
}

it('locks after five failures: 423 with Retry-After only for the correct password', function (): void {
    failFiveTimes($this);

    $this->login('ana.cruz', self::TEST_PASSWORD)
        ->assertStatus(423)
        ->assertHeader('Retry-After', '900')
        ->assertJsonPath('code', 'AUTH_LOCKED');
    $this->login('ana.cruz', 'still wrong')->assertStatus(401)->assertJsonPath('code', 'AUTH_INVALID_CREDENTIALS');

    $fresh = $this->user->fresh();
    expect($fresh->failed_attempts)->toBe(5)
        ->and($fresh->locked_until?->getTimestamp())->toBe($this->clock->now()->getTimestamp() + 900);
    $denied = array_filter($this->auditRows('auth.login'), fn ($r) => $r->outcome === 'denied');
    expect($denied)->toHaveCount(1);
});

it('audits the lockout and raises an ACCOUNT_LOCKED alert with only the user ULID and trace ID', function (): void {
    Log::spy();
    failFiveTimes($this);

    $locked = $this->auditRows('auth.locked');
    expect($locked)->toHaveCount(1)->and($locked[0]->subject_ulid)->toBe($this->user->ulid);
    Log::shouldHaveReceived('alert')->once()->withArgs(function (string $message, array $context): bool {
        return ($context['security_alert'] ?? null) === 'ACCOUNT_LOCKED'
            && $context['user_ulid'] === $this->user->ulid
            && array_key_exists('trace_id', $context)
            && array_keys($context) === ['security_alert', 'user_ulid', 'trace_id']
            && ! str_contains($message, 'ana.cruz');
    });
});

it('does not extend the lock with attempts made while locked', function (): void {
    failFiveTimes($this);
    $this->clock->advance('+5 minutes');
    $this->login('ana.cruz', 'wrong again')->assertStatus(401);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertStatus(423)->assertHeader('Retry-After', '600');

    expect($this->auditRows('auth.locked'))->toHaveCount(1)
        ->and($this->user->fresh()->failed_attempts)->toBe(5);
});

it('lets the user in after 15 minutes and resets the counters', function (): void {
    failFiveTimes($this);
    $this->clock->advance('+15 minutes');

    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk()->assertJsonPath('data.status', 'ok');

    $fresh = $this->user->fresh();
    expect($fresh->failed_attempts)->toBe(0)->and($fresh->locked_until)->toBeNull();
});

it('doubles a repeated lockout and raises REPEATED_LOCKOUT', function (): void {
    failFiveTimes($this);
    $this->clock->advance('+15 minutes +1 second');
    Log::spy();

    failFiveTimes($this);

    expect($this->user->fresh()->locked_until?->getTimestamp())->toBe($this->clock->now()->getTimestamp() + 1800);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertStatus(423)->assertHeader('Retry-After', '1800');
    expect($this->auditRows('auth.locked'))->toHaveCount(2);
    Log::shouldHaveReceived('alert')->withArgs(fn (string $m, array $c): bool => ($c['security_alert'] ?? null) === 'REPEATED_LOCKOUT'
        && $c['user_ulid'] === $this->user->ulid)->once();
});

it('does not lock an account for failures older than the 15-minute window', function (): void {
    for ($i = 0; $i < 4; $i++) {
        $this->login('ana.cruz', 'wrong '.$i)->assertStatus(401);
    }
    $this->clock->advance('+16 minutes');
    $this->login('ana.cruz', 'wrong again')->assertStatus(401);

    expect($this->user->fresh()->locked_until)->toBeNull();
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();
});
