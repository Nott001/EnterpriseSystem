<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Http\Middleware\EnforceViewAs;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

// ADR 040 item 6: "view as" — an admin sees a non-privileged user's point of view, read-only, data masked.

beforeEach(function (): void {
    $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-04T02:00:00Z'));
    $this->app->instance(Clock::class, $this->clock);
    $this->admin = $this->signInAs(['ADMIN'], ['display_name' => 'Ada Admin']);
    $this->cashier = $this->linkToEmployee($this->makeUser(['CASHIER'], ['display_name' => 'Cara Cashier', 'email' => 'cara@example.test']));
});

it('shows the viewed user in /auth/me with the admin named in the banner, and audits under the admin', function (): void {
    $this->postJson("/api/v1/users/{$this->cashier->ulid}/view-as")->assertOk()
        ->assertJsonPath('data.user.display_name', 'Cara Cashier')
        ->assertJsonPath('data.expires_at', '2026-12-04T02:30:00Z');

    $me = $this->getJson('/api/v1/auth/me')->assertOk();
    expect($me->json('data.user.display_name'))->toBe('Cara Cashier')
        ->and($me->json('data.user.email'))->toBe(EnforceViewAs::MASK)
        ->and($me->json('data.permissions'))->toContain('pos.sell')
        ->and($me->json('data.permissions'))->not->toContain('users.view_as')
        ->and($me->json('data.viewing_as.admin.display_name'))->toBe('Ada Admin');

    $row = DB::table('aud_logs')->where('action', 'user.view_as_started')->first();
    expect($row->actor_user_ulid)->toBe($this->admin->ulid)->and($row->subject_ulid)->toBe($this->cashier->ulid);
});

it('is read-only: writes are refused, leaving is allowed and audited', function (): void {
    $this->postJson("/api/v1/users/{$this->cashier->ulid}/view-as")->assertOk();

    $this->postJson('/api/v1/pos/shifts', ['opening_float_centavos' => 100])->assertForbidden()->assertJsonPath('code', 'VIEW_AS_READ_ONLY');
    $this->getJson('/api/v1/me/sessions')->assertForbidden()->assertJsonPath('code', 'VIEW_AS_HIDDEN');
    $this->getJson('/api/v1/me/profile')->assertForbidden()->assertJsonPath('code', 'VIEW_AS_HIDDEN');
    $this->getJson('/api/v1/me/avatar')->assertForbidden()->assertJsonPath('code', 'VIEW_AS_HIDDEN');
    $this->patchJson('/api/v1/me/profile', ['display_name' => 'X'])->assertForbidden()->assertJsonPath('code', 'VIEW_AS_READ_ONLY');

    $this->deleteJson('/api/v1/auth/view-as')->assertNoContent();
    expect($this->getJson('/api/v1/auth/me')->json('data.user.display_name'))->toBe('Ada Admin')
        ->and(DB::table('aud_logs')->where('action', 'user.view_as_ended')->value('actor_user_ulid'))->toBe($this->admin->ulid);
});

it('ends by itself after 30 minutes', function (): void {
    $this->postJson("/api/v1/users/{$this->cashier->ulid}/view-as")->assertOk();
    // 31 minutes later (the session's own idle timeout is tested elsewhere, so only the view-as clock moves).
    $state = session(SessionKeys::VIEW_AS);
    session([SessionKeys::VIEW_AS => ['until' => $this->clock->now()->getTimestamp() - 60] + $state]);

    expect($this->getJson('/api/v1/auth/me')->json('data.viewing_as'))->toBeNull()
        ->and($this->getJson('/api/v1/auth/me')->json('data.user.display_name'))->toBe('Ada Admin');
});

it('refuses yourself, admins and roles that may manage users, and callers without users.view_as', function (): void {
    $this->postJson("/api/v1/users/{$this->admin->ulid}/view-as")->assertStatus(422)->assertJsonPath('code', 'VIEW_AS_SELF');
    $other = $this->makeUser(['ADMIN']);
    $this->postJson("/api/v1/users/{$other->ulid}/view-as")->assertForbidden()->assertJsonPath('code', 'VIEW_AS_NOT_ALLOWED');
    $it = $this->makeUser(['ADMIN']);
    $this->postJson("/api/v1/users/{$it->ulid}/view-as")->assertForbidden();

    $this->flushSession();
    $this->signInAs(['HR']);
    $this->postJson("/api/v1/users/{$this->cashier->ulid}/view-as")->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
});

it('masks personal data and blanks payroll amounts', function (): void {
    $masked = EnforceViewAs::mask(['data' => [
        'email' => 'a@b.test', 'city' => 'Pasig', 'basic_rate_centavos' => 2_000_000, 'name' => 'Ana',
        'sensitive' => ['tin' => '•••-123'], 'revealable' => ['tin'], 'net_pay_centavos' => 500, 'items' => [['phone' => '0917']],
    ]], payroll: true);

    expect($masked['data'])->toEqual([
        'email' => EnforceViewAs::MASK, 'city' => EnforceViewAs::MASK, 'basic_rate_centavos' => null, 'name' => 'Ana',
        'sensitive' => new stdClass, 'revealable' => [], 'net_pay_centavos' => null, 'items' => [['phone' => EnforceViewAs::MASK]],
    ])
        ->and(EnforceViewAs::mask(['price_centavos' => 500], payroll: false))->toBe(['price_centavos' => 500]);
});
