<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Tests\Feature\Account\Support\SessionRows;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:SESS-04');

beforeEach(fn () => config(['session.driver' => 'database']));

it('lists the user\'s sessions with a current flag and no raw session IDs', function (): void {
    $user = $this->signInAs(['EMPLOYEE']);
    $current = SessionRows::signedIn($user, '192.0.2.10', 'Firefox', 1_800_000_100);
    $other = SessionRows::signedIn($user, '192.0.2.20', 'Safari', 1_800_000_000);
    SessionRows::signedIn($this->makeUser(['EMPLOYEE']));

    $response = $this->withCredentials()->withCookie(config('session.cookie'), $current)->getJson('/api/v1/me/sessions')->assertOk();

    $data = collect($response->json('data'))->keyBy('ip');
    expect($response->json('data'))->toHaveCount(2)
        ->and(array_keys($response->json('data.0')))->toBe(['id', 'ip', 'user_agent', 'last_active_at', 'current'])
        ->and($data['192.0.2.10']['current'])->toBeTrue()
        ->and($data['192.0.2.20']['current'])->toBeFalse()
        ->and($data['192.0.2.20']['id'])->toBe(hash('sha256', $other))
        ->and($data['192.0.2.20']['user_agent'])->toBe('Safari')
        ->and($data['192.0.2.20']['last_active_at'])->toBe('2027-01-15T08:00:00Z')
        ->and($response->getContent())->not->toContain($current)->not->toContain($other);
});

it('revokes another session so its cookie no longer signs in', function (): void {
    $user = $this->makeUser(['EMPLOYEE']);
    $current = SessionRows::signedIn($user);
    $other = SessionRows::signedIn($user, '192.0.2.20', 'Safari');

    SessionRows::asCookie($this, $other)->getJson('/api/v1/me/sessions')->assertOk();

    SessionRows::asCookie($this, $current)->deleteJson('/api/v1/me/sessions/'.hash('sha256', $other))->assertNoContent();

    expect(DB::table('sessions')->where('id', $other)->exists())->toBeFalse()
        ->and(DB::table('aud_logs')->where('action', 'session.revoked')->where('subject_ulid', $user->ulid)->count())->toBe(1);
    SessionRows::asCookie($this, $other)->getJson('/api/v1/me/sessions')->assertUnauthorized();
});

it('refuses to revoke the current session', function (): void {
    $user = $this->signInAs(['EMPLOYEE']);
    $current = SessionRows::signedIn($user);

    $this->withCredentials()->withCookie(config('session.cookie'), $current)
        ->deleteJson('/api/v1/me/sessions/'.hash('sha256', $current))
        ->assertStatus(422)->assertJsonPath('code', 'VALIDATION');
});

it('answers 404 for a session that is not the user\'s', function (): void {
    $this->signInAs(['EMPLOYEE']);
    $someoneElses = SessionRows::signedIn($this->makeUser(['EMPLOYEE']));

    $this->deleteJson('/api/v1/me/sessions/'.hash('sha256', $someoneElses))->assertNotFound();
    $this->deleteJson('/api/v1/me/sessions/not-a-hash')->assertNotFound();
    expect(DB::table('sessions')->where('id', $someoneElses)->exists())->toBeTrue();
});
