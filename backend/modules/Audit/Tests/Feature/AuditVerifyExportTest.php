<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Audit\Contracts\ChainStatus;
use Modules\Audit\Tests\Support\AuditViewerHelpers;
use Modules\Privacy\Tests\Support\FakePrivacyNotices;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class, AuditViewerHelpers::class);

beforeEach(function (): void {
    FakePrivacyNotices::bind();
    $this->clock = new FrozenClock(new DateTimeImmutable('2026-11-20T08:00:00Z'));
    app()->instance(Clock::class, $this->clock);
});

function systemAudit(string $action, ?string $reason = null, ?AuditSubject $subject = null): string
{
    $ulid = app(AuditLogger::class)->record($action, $subject, reason: $reason);
    app()->forgetScopedInstances();

    return $ulid;
}

it('verifies a range, audits audit.verified and reports it through ChainStatus', function (): void {
    systemAudit('test.one');
    systemAudit('test.two');
    $this->signInAuditor();

    $this->postJson('/api/v1/audit-logs/verify', ['from' => '2026-11-20T00:00:00+08:00', 'to' => '2026-11-21T00:00:00Z'])
        ->assertOk()
        ->assertExactJson(['data' => ['valid' => true, 'checked' => 2, 'first_invalid_id' => null]]);

    $row = $this->lastAuditRow('audit.verified');
    expect($row->outcome)->toBe('success')
        ->and(json_decode($row->changes, true)['after'])->toHaveCount(5)->toMatchArray([
            'checked' => 2, 'first_invalid_id' => null, 'from' => '2026-11-19T16:00:00Z', 'to' => '2026-11-21T00:00:00Z', 'valid' => true,
        ]);

    $status = app(ChainStatus::class)->lastVerification();
    expect($status->valid)->toBeTrue()->and($status->checked)->toBe(2)
        ->and($status->at->format(DATE_ATOM))->toBe('2026-11-20T08:00:00+00:00');
});

it('verify is audited as audit.verified with outcome failed and raises AUDIT_CHAIN_INVALID', function (): void {
    systemAudit('test.one');
    $forged = $this->forgeAuditRow('2026-11-20 08:00:00.000000');
    $this->signInAuditor();
    Log::spy();

    $this->postJson('/api/v1/audit-logs/verify', ['from' => '2026-11-20T00:00:00Z', 'to' => '2026-11-21T00:00:00Z'])
        ->assertOk()
        ->assertExactJson(['data' => ['valid' => false, 'checked' => 2, 'first_invalid_id' => $forged]]);

    expect($this->lastAuditRow('audit.verified')->outcome)->toBe('failed')
        ->and(app(ChainStatus::class)->lastVerification()->valid)->toBeFalse();
    Log::shouldHaveReceived('alert')->once()->withArgs(fn (string $message, array $context): bool => $context['security_alert'] === 'AUDIT_CHAIN_INVALID'
        && array_keys($context) === ['security_alert', 'trace_id'] && is_string($context['trace_id']));
});

it('checks only the rows inside the range', function (): void {
    systemAudit('test.day1');
    $this->clock->advance('+1 day');
    systemAudit('test.day2a');
    systemAudit('test.day2b');
    $this->forgeAuditRow('2026-11-22 09:00:00.000000');
    $this->signInAuditor();

    $this->postJson('/api/v1/audit-logs/verify', ['from' => '2026-11-21T00:00:00Z', 'to' => '2026-11-22T00:00:00Z'])
        ->assertOk()->assertExactJson(['data' => ['valid' => true, 'checked' => 2, 'first_invalid_id' => null]]);
    $this->postJson('/api/v1/audit-logs/verify', ['from' => '2026-11-25T00:00:00Z', 'to' => '2026-11-26T00:00:00Z'])
        ->assertOk()->assertExactJson(['data' => ['valid' => true, 'checked' => 0, 'first_invalid_id' => null]]);
});

it('validates the verify range', function (array $body, string $field): void {
    $this->signInAuditor();

    $this->postJson('/api/v1/audit-logs/verify', $body)->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with([
    'missing from' => [['to' => '2026-11-21T00:00:00Z'], 'from'],
    'to before from' => [['from' => '2026-11-21T00:00:00Z', 'to' => '2026-11-20T00:00:00Z'], 'to'],
    'more than 366 days' => [['from' => '2025-01-01T00:00:00Z', 'to' => '2026-01-02T00:00:01Z'], 'to'],
    'no offset' => [['from' => '2026-11-20T00:00:00', 'to' => '2026-11-21T00:00:00Z'], 'from'],
    'unknown field' => [['from' => '2026-11-20T00:00:00Z', 'to' => '2026-11-21T00:00:00Z', 'all' => true], 'all'],
]);

it('needs re-auth to verify and to export', function (string $route): void {
    $this->signInAs(['AUDITOR']);

    $this->postJson($route, ['from' => '2026-11-20T00:00:00Z', 'to' => '2026-11-21T00:00:00Z'])
        ->assertUnauthorized()->assertJsonPath('code', 'REAUTH_REQUIRED');
})->with(['/api/v1/audit-logs/verify', '/api/v1/audit-logs/export']);

it('exports a CSV with a header row, guarded cells and an audit.exported row', function (): void {
    systemAudit('user.created', '=1+1', new AuditSubject('user', '01KB0EMP000000000000000000'));
    systemAudit('user.disabled', '@SUM(A1)');
    systemAudit('auth.login', 'not exported');
    $this->signInAuditor();

    $response = $this->postJson('/api/v1/audit-logs/export', ['module' => 'user'])->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('text/csv; charset=utf-8')
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="audit-log-20261120T080000Z.csv"');

    $lines = array_map(fn (string $line): array => str_getcsv($line, escape: ''), array_values(array_filter(explode("\r\n", $response->streamedContent()))));
    expect($lines[0])->toBe(['occurred_at', 'id', 'actor_id', 'actor_name', 'actor_roles', 'action', 'subject_type', 'subject_id', 'outcome', 'ip', 'trace_id', 'reason'])
        ->and($lines)->toHaveCount(3)
        ->and($lines[1][5])->toBe('user.created')
        ->and($lines[1][7])->toBe('01KB0EMP000000000000000000')
        ->and($lines[1][11])->toBe("'=1+1")
        ->and($lines[2][11])->toBe("'@SUM(A1)");

    $row = $this->lastAuditRow('audit.exported');
    expect(json_decode($row->changes, true)['after'])->toHaveCount(2)->toMatchArray(['filters' => ['module' => 'user'], 'rows' => 2]);
});

it('refuses an export of more than 10,000 rows', function (): void {
    $rows = [];
    for ($i = 0; $i < 10001; $i++) {
        $rows[] = ['ulid' => sprintf('01KB0BULK%017d', $i), 'occurred_at' => '2026-11-20 08:00:00.000000', 'action' => 'bulk.event',
            'outcome' => 'success', 'prev_hash' => str_repeat('0', 64), 'hash' => hash('sha256', (string) $i)];
    }
    foreach (array_chunk($rows, 2000) as $chunk) {
        DB::table('aud_logs')->insert($chunk);
    }
    $this->signInAuditor();

    $this->postJson('/api/v1/audit-logs/export', ['action' => 'bulk.event'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'EXPORT_TOO_LARGE')
        ->assertJsonPath('detail', 'This export has 10,001 rows; the limit is 10,000. Narrow the date range.');
    expect(DB::table('aud_logs')->where('action', 'audit.exported')->count())->toBe(0);
});

it('validates export filters', function (array $body, string $field): void {
    $this->signInAuditor();

    $this->postJson('/api/v1/audit-logs/export', $body)->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with([
    'unknown field' => [['sort' => 'hash'], 'sort'],
    'bad ip' => [['ip' => 'localhost'], 'ip'],
    'from after to' => [['from' => '2026-11-21T00:00:00Z', 'to' => '2026-11-20T00:00:00Z'], 'to'],
    'bad outcome' => [['outcome' => 'maybe'], 'outcome'],
]);
