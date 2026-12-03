<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Privacy\Tests\Support\FakePrivacyNotices;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:DATA-08');

beforeEach(function (): void {
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-11-30T02:00:00Z')));
});

function acknowledgment(string $userUlid): ?object
{
    return DB::table('prv_acknowledgments')->where('user_ulid', $userUlid)->first();
}

it('with a published notice, an unacknowledged user gets 403 PRIVACY_ACK_REQUIRED on /users but 200 on /auth/me', function (): void {
    FakePrivacyNotices::bind(1);
    $this->signInAs(['ADMIN']);

    $this->getJson('/api/v1/users')->assertForbidden()
        ->assertJsonPath('code', 'PRIVACY_ACK_REQUIRED')
        ->assertJsonPath('detail', 'Read and acknowledge the privacy notice to continue.');
    $this->getJson('/api/v1/auth/me')->assertOk();
    $this->getJson('/api/v1/me/privacy-acknowledgment')->assertOk()
        ->assertExactJson(['data' => ['current_version' => 1, 'acknowledged' => false]]);
    $this->getJson('/api/v1/health')->assertOk();
});

it('acknowledging stores user, version, time and IP and lifts the gate', function (): void {
    FakePrivacyNotices::bind(1);
    $user = $this->signInAs(['ADMIN']);

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.23'])
        ->postJson('/api/v1/me/privacy-acknowledgment', ['version' => 1])->assertNoContent();

    $row = acknowledgment($user->ulid);
    expect($row->notice_version)->toBe(1)
        ->and($row->ip)->toBe('198.51.100.23')
        ->and($row->acknowledged_at)->toStartWith('2026-11-30 02:00:00');
    $audit = DB::table('aud_logs')->where('action', 'privacy.acknowledged')->first();
    expect($audit->actor_user_ulid)->toBe($user->ulid)
        ->and($audit->subject_type)->toBe('privacy_notice')
        ->and(json_decode($audit->changes, true)['after'])->toBe(['version' => 1]);

    $this->getJson('/api/v1/users')->assertOk();
    $this->getJson('/api/v1/me/privacy-acknowledgment')->assertExactJson(['data' => ['current_version' => 1, 'acknowledged' => true]]);
});

it('is idempotent: a second acknowledgment keeps the first record and writes no second audit row', function (): void {
    FakePrivacyNotices::bind(1);
    $user = $this->signInAs(['EMPLOYEE']);

    $this->postJson('/api/v1/me/privacy-acknowledgment', ['version' => 1])->assertNoContent();
    $this->postJson('/api/v1/me/privacy-acknowledgment', ['version' => 1])->assertNoContent();

    expect(DB::table('prv_acknowledgments')->where('user_ulid', $user->ulid)->count())->toBe(1)
        ->and(DB::table('aud_logs')->where('action', 'privacy.acknowledged')->count())->toBe(1);
});

it('publishing version 2 brings the gate back', function (): void {
    $notices = FakePrivacyNotices::bind(1);
    $this->signInAs(['ADMIN']);
    $this->postJson('/api/v1/me/privacy-acknowledgment', ['version' => 1])->assertNoContent();
    $this->getJson('/api/v1/users')->assertOk();

    $notices->publish(2);

    $this->getJson('/api/v1/users')->assertForbidden()->assertJsonPath('code', 'PRIVACY_ACK_REQUIRED');
    $this->postJson('/api/v1/me/privacy-acknowledgment', ['version' => 2])->assertNoContent();
    $this->getJson('/api/v1/users')->assertOk();
});

it('acknowledging an old version gives 409 PRIVACY_NOTICE_OUTDATED', function (): void {
    FakePrivacyNotices::bind(2);
    $user = $this->signInAs(['ADMIN']);

    $this->postJson('/api/v1/me/privacy-acknowledgment', ['version' => 1])->assertStatus(409)
        ->assertJsonPath('code', 'PRIVACY_NOTICE_OUTDATED');

    expect(acknowledgment($user->ulid))->toBeNull();
    $this->getJson('/api/v1/users')->assertForbidden();
});

it('no gate when nothing is published', function (): void {
    FakePrivacyNotices::bind();
    $this->signInAs(['ADMIN']);

    $this->getJson('/api/v1/users')->assertOk();
    $this->getJson('/api/v1/me/privacy-acknowledgment')->assertExactJson(['data' => ['current_version' => null, 'acknowledged' => true]]);
    $this->postJson('/api/v1/me/privacy-acknowledgment', ['version' => 1])->assertNotFound()
        ->assertJsonPath('code', 'PRIVACY_NOTICE_NOT_PUBLISHED');
});

it('validates the acknowledgment body', function (array $body): void {
    FakePrivacyNotices::bind(1);
    $this->signInAs(['ADMIN']);

    $this->postJson('/api/v1/me/privacy-acknowledgment', $body)->assertUnprocessable();
})->with([
    'missing version' => [[]],
    'version as text' => [['version' => 'one']],
    'unknown field' => [['version' => 1, 'accept' => true]],
]);

it('leaves guests and restricted sign-in stages to the other middleware', function (): void {
    FakePrivacyNotices::bind(1);

    $this->getJson('/api/v1/users')->assertUnauthorized();

    $user = $this->makeUser(['ADMIN'], ['must_change_password' => true]);
    $this->signInPending($user, SessionStage::PasswordChange);
    $this->postJson('/api/v1/me/password', [])->assertUnprocessable();
});

it('reads the notice once per request and the acknowledgment only until it is cached in the session', function (): void {
    $notices = FakePrivacyNotices::bind(1);
    $this->signInAs(['ADMIN']);
    $this->postJson('/api/v1/me/privacy-acknowledgment', ['version' => 1])->assertNoContent();

    $notices->reads = 0;
    DB::enableQueryLog();
    $this->getJson('/api/v1/roles')->assertOk();

    expect($notices->reads)->toBe(1)
        ->and(collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'prv_acknowledgments')))->toBeEmpty();
});

it('needs a sign-in for the acknowledgment endpoints', function (): void {
    FakePrivacyNotices::bind(1);

    $this->getJson('/api/v1/me/privacy-acknowledgment')->assertUnauthorized();
    $this->postJson('/api/v1/me/privacy-acknowledgment', ['version' => 1])->assertUnauthorized();
});
