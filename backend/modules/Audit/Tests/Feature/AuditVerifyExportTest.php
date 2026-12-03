<?php

declare(strict_types=1);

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

it('needs re-auth to verify', function (string $route): void {
    $this->signInAs(['AUDITOR']);

    $this->postJson($route, ['from' => '2026-11-20T00:00:00Z', 'to' => '2026-11-21T00:00:00Z'])
        ->assertUnauthorized()->assertJsonPath('code', 'REAUTH_REQUIRED');
})->with(['/api/v1/audit-logs/verify']);
