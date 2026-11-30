<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Audit\Contracts\FieldClassification;
use Modules\Audit\Domain\ChangeSet;
use Modules\Privacy\Tests\Support\FakePrivacyNotices;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Modules\Audit\Tests\Support\AuditViewerHelpers;
use Tests\Support\SignsIn;

uses(SignsIn::class, AuditViewerHelpers::class);

const SUBJECT_ULID = '01KB0EMP000000000000000000';

beforeEach(function (): void {
    FakePrivacyNotices::bind();
    $this->clock = new FrozenClock(new DateTimeImmutable('2026-11-20T08:00:00Z'));
    app()->instance(Clock::class, $this->clock);
});

it('lists rows newest first with actor names and roles', function (): void {
    $ana = $this->makeUser(['ADMIN'], ['username' => 'ana.cruz', 'display_name' => 'Ana Cruz']);
    $this->auditAs($ana, 'user.created', new AuditSubject('user', SUBJECT_ULID));
    $this->clock->advance('+1 minute');
    $this->auditAs(null, 'settings.updated', new AuditSubject('settings.company'));
    $this->signInAuditor();

    $response = $this->getJson('/api/v1/audit-logs')->assertOk();

    expect($response->json('meta.page.total'))->toBe(2)
        ->and($response->json('data.0.action'))->toBe('settings.updated')
        ->and($response->json('data.0.subject_type'))->toBe('settings.company')
        ->and($response->json('data.0.subject_id'))->toBeNull()
        ->and($response->json('data.0.actor'))->toBe(['id' => null, 'name' => null, 'roles' => []])
        ->and($response->json('data.1'))->toMatchArray([
            'action' => 'user.created',
            'module' => 'user',
            'subject_type' => 'user',
            'subject_id' => SUBJECT_ULID,
            'outcome' => 'success',
            'occurred_at' => '2026-11-20T08:00:00Z',
        ])
        ->and($response->json('data.1.actor'))->toBe(['id' => $ana->ulid, 'name' => 'Ana Cruz', 'roles' => ['ADMIN']])
        ->and(array_keys($response->json('data.1')))->toBe(['id', 'occurred_at', 'actor', 'action', 'module', 'subject_type', 'subject_id', 'outcome', 'ip', 'trace_id', 'reason']);

    $this->getJson('/api/v1/audit-logs?sort=occurred_at')->assertOk()->assertJsonPath('data.0.action', 'user.created');
});

it('filters by action and by actor username', function (): void {
    $ana = $this->makeUser(['ADMIN'], ['username' => 'ana.cruz']);
    $ben = $this->makeUser(['ADMIN'], ['username' => 'ben.reyes']);
    $this->auditAs($ana, 'user.created', new AuditSubject('user', SUBJECT_ULID));
    $this->auditAs($ana, 'user.disabled', new AuditSubject('user', SUBJECT_ULID));
    $this->auditAs($ben, 'user.created', new AuditSubject('user', SUBJECT_ULID));
    $this->signInAuditor();

    $byAction = $this->getJson('/api/v1/audit-logs?filter[action]=user.created')->assertOk();
    $byActor = $this->getJson('/api/v1/audit-logs?filter[actor]=ana.cruz')->assertOk();
    $both = $this->getJson('/api/v1/audit-logs?filter[actor]=ana.cruz&filter[action]=user.created')->assertOk();

    expect($byAction->json('meta.page.total'))->toBe(2)
        ->and(array_column($byActor->json('data'), 'action'))->toBe(['user.disabled', 'user.created'])
        ->and($both->json('meta.page.total'))->toBe(1)
        ->and($this->getJson('/api/v1/audit-logs?filter[actor]=nobody.here')->assertOk()->json('data'))->toBe([]);
});

it('filters by module, subject, outcome, ip and a half-open time range', function (): void {
    $this->auditAs(null, 'auth.login', new AuditSubject('user', SUBJECT_ULID), outcome: AuditOutcome::Failed);
    $this->clock->advance('+1 hour');
    $this->auditAs(null, 'auth.logout', new AuditSubject('user', SUBJECT_ULID));
    $this->clock->advance('+1 hour');
    $this->auditAs(null, 'user.created', new AuditSubject('user', '01KB0EMP000000000000000001'));
    $this->auditAs(null, 'authx.other');
    $this->signInAuditor();

    $total = fn (string $query): int => $this->getJson('/api/v1/audit-logs?'.$query)->assertOk()->json('meta.page.total');

    expect($total('filter[module]=auth'))->toBe(2)
        ->and($total('filter[subject_type]=user&filter[subject_id]='.SUBJECT_ULID))->toBe(2)
        ->and($total('filter[outcome]=failed'))->toBe(1)
        ->and($total('filter[ip]=192.0.2.1'))->toBe(0)
        ->and($total('filter[from]=2026-11-20T09:00:00%2B00:00'))->toBe(3)
        ->and($total('filter[from]=2026-11-20T16:00:00%2B08:00&filter[to]=2026-11-20T10:00:00Z'))->toBe(2)
        ->and($total('filter[to]=2026-11-20T09:00:00Z'))->toBe(1);
});

it('matches a dotted subject type exactly', function (): void {
    $this->auditAs(null, 'settings.updated', new AuditSubject('settings.company'));
    $this->auditAs(null, 'settings.updated', new AuditSubject('settings.regional'));
    $this->signInAuditor();

    expect($this->getJson('/api/v1/audit-logs?filter[subject_type]=settings.company')->json('meta.page.total'))->toBe(1);
});

it('treats % and _ in filters literally', function (): void {
    $this->auditAs(null, 'user.created', new AuditSubject('user', SUBJECT_ULID));
    $this->auditAs(null, 'auth.login');
    $this->signInAuditor();

    foreach (['filter[action]=user.%25', 'filter[action]=user.create_', 'filter[subject_type]=use_', 'filter[subject_type]=%25', 'filter[module]=au%25', 'filter[module]=aut_'] as $query) {
        expect($this->getJson('/api/v1/audit-logs?'.$query)->assertOk()->json('meta.page.total'))->toBe(0, $query);
    }
});

it('rejects hostile list input', function (string $query, int $status, string $field): void {
    $this->signInAuditor();

    $response = $this->getJson('/api/v1/audit-logs?'.$query)->assertStatus($status);
    if ($status === 400) {
        $response->assertJsonPath('code', 'INVALID_QUERY_PARAMETER');
        expect($response->json('detail'))->toContain($field);
    } else {
        $response->assertJsonPath('code', 'VALIDATION_FAILED')->assertJsonValidationErrors([$field]);
    }
})->with([
    'sort by a column that is not whitelisted' => ['sort=hash', 400, 'sort'],
    'sort by action' => ['sort=-action', 400, 'sort'],
    'unknown filter' => ['filter[changes]=x', 400, 'filter[changes]'],
    'page size over 100' => ['page[size]=101', 400, 'page[size]'],
    'ip that is not an ip' => ['filter[ip]=1.2.3.4%27%20OR%201%3D1', 422, 'filter.ip'],
    'from after to' => ['filter[from]=2026-11-21T00:00:00Z&filter[to]=2026-11-20T00:00:00Z', 422, 'filter.to'],
    'from equals to' => ['filter[from]=2026-11-21T00:00:00Z&filter[to]=2026-11-21T00:00:00Z', 422, 'filter.to'],
    'from without an offset' => ['filter[from]=2026-11-21T00:00:00', 422, 'filter.from'],
    'from as a calendar day' => ['filter[from]=2026-11-21', 422, 'filter.from'],
    'impossible date' => ['filter[to]=2026-02-30T00:00:00Z', 422, 'filter.to'],
    'subject id that is not a ULID' => ['filter[subject_id]=123', 422, 'filter.subject_id'],
    'unknown outcome' => ['filter[outcome]=ok', 422, 'filter.outcome'],
    'action too long' => ['filter[action]='.str_repeat('a', 65), 422, 'filter.action'],
]);

it('shows one row with its redacted changes and hashes', function (): void {
    app(ClassificationRegistry::class)->register('employee', ['tin' => FieldClassification::SPI]);
    $ulid = $this->auditAs(null, 'employee.updated', new AuditSubject('employee', SUBJECT_ULID), after: ['tin' => '123456789', 'branch' => 'MNL']);
    $this->signInAuditor();

    $response = $this->getJson('/api/v1/audit-logs/'.$ulid)->assertOk();
    $row = DB::table('aud_logs')->where('ulid', $ulid)->first();

    expect($response->json('data.changes'))->toEqual(['before' => [], 'after' => ['branch' => 'MNL', 'tin' => ChangeSet::REDACTED]])
        ->and($response->json('data.hash'))->toBe($row->hash)
        ->and($response->json('data.prev_hash'))->toBe($row->prev_hash)
        ->and($response->json('data'))->toHaveKeys(['user_agent', 'terminal_id', 'id', 'actor', 'module'])
        ->and($response->getContent())->not->toContain('123456789');
});

it('answers 404 for an unknown or malformed row id', function (): void {
    $this->signInAuditor();

    $this->getJson('/api/v1/audit-logs/01KB0NOPE00000000000000000')->assertNotFound();
    $this->getJson('/api/v1/audit-logs/not-a-ulid')->assertNotFound();
});

it('gives 403 to a user without audit.read', function (string $route, string $method): void {
    $this->signInAs(['ADMIN']);
    $this->satisfyReauth();

    $this->json($method, $route, [])->assertForbidden();
})->with([
    ['/api/v1/audit-logs', 'GET'],
    ['/api/v1/audit-logs/01KB0NOPE00000000000000000', 'GET'],
    ['/api/v1/audit-logs/verify', 'POST'],
    ['/api/v1/audit-logs/export', 'POST'],
]);

it('needs a sign-in', function (): void {
    $this->getJson('/api/v1/audit-logs')->assertUnauthorized();
});
