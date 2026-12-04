<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Settings\Application\PrivacyNoticeStore;
use Modules\Settings\Contracts\PrivacyNotice;
use Modules\Settings\Contracts\PrivacyNotices;
use Modules\Settings\Tests\Feature\Http\Support;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:DATA-08');

beforeEach(function (): void {
    $this->admin = $this->signInAs(['ADMIN']);
    $this->satisfyReauth();
});

it('GET /privacy/notice is 404 PRIVACY_NOTICE_NOT_PUBLISHED before the first publish', function (): void {
    $this->flushSession();
    app('auth')->guard('web')->forgetUser();

    $this->getJson('/api/v1/privacy/notice')->assertNotFound()->assertJsonPath('code', 'PRIVACY_NOTICE_NOT_PUBLISHED');
    expect(app(PrivacyNotices::class)->current())->toBeNull();
});

it('publishes version 1 then 2', function (): void {
    $this->postJson('/api/v1/privacy/notices', ['body_md' => "# Privacy\n\nWe keep your data safe."])
        ->assertCreated()
        ->assertHeader('Location', '/api/v1/privacy/notice')
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.body_md', "# Privacy\n\nWe keep your data safe.");
    // The publisher meets the acknowledgment gate like everyone else (ADR 026 item 9).
    $this->postJson('/api/v1/privacy/notices', ['body_md' => 'Version two.'])->assertForbidden()
        ->assertJsonPath('code', 'PRIVACY_ACK_REQUIRED');
    $this->postJson('/api/v1/me/privacy-acknowledgment', ['version' => 1])->assertNoContent();
    $this->postJson('/api/v1/privacy/notices', ['body_md' => 'Version two.'])
        ->assertCreated()
        ->assertJsonPath('data.version', 2);

    expect(DB::table('sys_privacy_notices')->orderBy('version')->pluck('published_by')->all())
        ->toBe([$this->admin->ulid, $this->admin->ulid]);
    expect(app(PrivacyNotices::class)->current()?->version)->toBe(2);

    $this->flushSession();
    app('auth')->guard('web')->forgetUser();
    $this->getJson('/api/v1/privacy/notice')
        ->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.body_md', 'Version two.')
        ->assertJsonPath('data.body_html', "<p>Version two.</p>\n")
        ->assertJsonStructure(['data' => ['published_at']]);
});

it('escapes raw HTML and drops javascript: links in body_html', function (): void {
    $md = "<script>alert(1)</script>\n\n[click](javascript:alert(1)) <img src=x onerror=alert(1)> [ok](https://example.test)";
    $html = $this->postJson('/api/v1/privacy/notices', ['body_md' => $md])->assertCreated()->json('data.body_html');

    expect($html)->not->toContain('<script')
        ->and($html)->toContain('&lt;script&gt;')
        ->and($html)->not->toContain('javascript:')
        ->and($html)->not->toContain('<img')
        ->and($html)->toContain('<a href="https://example.test">ok</a>');
});

it('audits privacy_notice.published', function (): void {
    $this->postJson('/api/v1/privacy/notices', ['body_md' => 'Hello.'])->assertCreated();

    $rows = Support::auditRows('privacy_notice.published');
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->subject_type)->toBe('privacy_notice')
        ->and($rows[0]->subject_ulid)->toBeNull()
        ->and($rows[0]->actor_user_ulid)->toBe($this->admin->ulid)
        ->and(json_decode($rows[0]->changes, true))->toEqual(['before' => [], 'after' => ['version' => 1]]);
});

it('validates the body', function (): void {
    $this->postJson('/api/v1/privacy/notices', ['body_md' => ''])->assertUnprocessable()->assertJsonStructure(['errors' => ['body_md']]);
    $this->postJson('/api/v1/privacy/notices', ['body_md' => str_repeat('a', 20_001)])->assertUnprocessable();
    $this->postJson('/api/v1/privacy/notices', ['body_md' => 'ok', 'version' => 9])
        ->assertUnprocessable()->assertJsonPath('errors.version.0', 'This field is not allowed.');
    $this->postJson('/api/v1/privacy/notices', ['body_md' => 'Pay with 4111-1111-1111-1111'])
        ->assertUnprocessable()->assertJsonPath('errors.body_md.0', 'This looks like a card number. Remove it.');

    expect(DB::table('sys_privacy_notices')->count())->toBe(0);
});

it('needs re-auth to publish', function (): void {
    $this->flushSession();
    $this->signInAs(['ADMIN']);
    $this->postJson('/api/v1/privacy/notices', ['body_md' => 'x'])->assertUnauthorized()->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('needs settings.manage to publish', function (): void {
    $this->flushSession();
    $this->signInAs(['TEST_AUDITOR']);
    $this->satisfyReauth();
    $this->postJson('/api/v1/privacy/notices', ['body_md' => 'x'])->assertForbidden();
});

it('answers 409 and writes nothing when another publish takes the same version', function (): void {
    $real = app(PrivacyNoticeStore::class);
    app()->instance(PrivacyNoticeStore::class, new class($real) implements PrivacyNoticeStore
    {
        public function __construct(private PrivacyNoticeStore $real) {}

        public function latestVersion(): int
        {
            $version = $this->real->latestVersion();
            // A concurrent publish commits version 1 right after we read MAX(version).
            $this->real->insert($version + 1, 'Theirs', new DateTimeImmutable('2026-11-30 00:00:00'), '01JD5Z8Q3N4M6P7R8S9T0V1W2X');

            return $version;
        }

        public function insert(int $version, string $bodyMd, DateTimeImmutable $publishedAt, string $publishedBy): bool
        {
            return $this->real->insert($version, $bodyMd, $publishedAt, $publishedBy);
        }

        public function find(int $version): ?PrivacyNotice
        {
            return $this->real->find($version);
        }
    });

    $this->postJson('/api/v1/privacy/notices', ['body_md' => 'Ours'])->assertConflict()->assertJsonPath('code', 'PRIVACY_NOTICE_CONFLICT');

    expect(Support::auditRows('privacy_notice.published'))->toBe([]);
});
