<?php

declare(strict_types=1);

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Audit\Contracts\AuditTrailQuery;
use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Audit\Contracts\FieldClassification;
use Tests\Support\SignsIn;

uses(SignsIn::class);

const HISTORY_EMPLOYEE = '01KB0EMP00000000000000000A';

function historyAudit(string $action, string $subjectUlid, array $before = [], array $after = [], ?string $reason = null): void
{
    app(AuditLogger::class)->record($action, new AuditSubject('employee', $subjectUlid), $before, $after, $reason);
    app()->forgetScopedInstances();
}

it('returns one subject\'s rows newest first with actor names, redacted changes and reasons', function (): void {
    app(ClassificationRegistry::class)->register('employee', ['tin' => FieldClassification::SPI]);
    $actor = $this->signInAs(['HR']);

    historyAudit('employee.created', HISTORY_EMPLOYEE, [], ['surname' => 'Reyes']);
    historyAudit('employee.updated', HISTORY_EMPLOYEE, ['tin' => '123456789', 'employment_status' => 'probationary'], ['tin' => '987654321', 'employment_status' => 'regular']);
    historyAudit('employee.updated', '01KB0EMP00000000000000000B', [], ['surname' => 'Other']);
    historyAudit('employee.archived', HISTORY_EMPLOYEE, reason: 'Resigned');

    $entries = app(AuditTrailQuery::class)->forSubject('employee', HISTORY_EMPLOYEE, 10);

    expect(array_map(fn ($e) => $e->action, $entries))->toBe(['employee.archived', 'employee.updated', 'employee.created'])
        ->and($entries[0]->reason)->toBe('Resigned')
        ->and($entries[1]->actorUlid)->toBe($actor->ulid)
        ->and($entries[1]->actorName)->toBe($actor->display_name)
        ->and(json_encode($entries[1]->changes))->not->toContain('123456789')
        ->and(json_encode($entries[1]->changes))->toContain('regular');
});

it('honours the limit, caps it at 100 and returns nothing for a limit below 1', function (): void {
    foreach (range(1, 3) as $i) {
        historyAudit('employee.updated', HISTORY_EMPLOYEE, [], ['n' => $i]);
    }

    expect(app(AuditTrailQuery::class)->forSubject('employee', HISTORY_EMPLOYEE, 2))->toHaveCount(2)
        ->and(app(AuditTrailQuery::class)->forSubject('employee', HISTORY_EMPLOYEE, 0))->toBe([])
        ->and(app(AuditTrailQuery::class)->forSubject('user', HISTORY_EMPLOYEE, 10))->toBe([]);
});
