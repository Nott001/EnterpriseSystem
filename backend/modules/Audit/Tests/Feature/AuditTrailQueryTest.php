<?php

declare(strict_types=1);

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Audit\Contracts\AuditTrailQuery;
use Tests\Feature\Http\Support\HttpTestDoubles;

pest()->group('control:LOG-01');

const TRAIL_ANA = '01JD5Z8Q3N4M6P7R8S9T0V1W2A';
const TRAIL_BEN = '01JD5Z8Q3N4M6P7R8S9T0V1W2B';

it("returns a user's own events and events about them, newest first, filtered and limited", function (): void {
    HttpTestDoubles::signIn($this->app, TRAIL_ANA);
    $log = app(AuditLogger::class);
    $log->record('auth.login', new AuditSubject('user', TRAIL_ANA));
    $log->record('password.changed', new AuditSubject('user', TRAIL_ANA));
    $log->record('employee.updated', new AuditSubject('employee', '01JD5Z8Q3N4M6P7R8S9T0V1W2E'));
    HttpTestDoubles::signIn($this->app, TRAIL_BEN);
    $log->record('auth.login', new AuditSubject('user', TRAIL_BEN));
    $log->record('user.disabled', new AuditSubject('user', TRAIL_ANA));

    $entries = app(AuditTrailQuery::class)->recentForUser(TRAIL_ANA, ['auth.login', 'password.changed', 'user.disabled'], 3);

    expect(array_map(fn ($e) => $e->action, $entries))->toBe(['user.disabled', 'password.changed', 'auth.login'])
        ->and($entries[0]->outcome)->toBe('success')
        ->and($entries[0]->occurredAt)->toBeInstanceOf(DateTimeImmutable::class);
});
