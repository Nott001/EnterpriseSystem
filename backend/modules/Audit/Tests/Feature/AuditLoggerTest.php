<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Audit\Contracts\FieldClassification;
use Modules\Audit\Domain\AuditChain;
use Modules\Shared\Application\ActorResolver;

pest()->group('control:LOG-01');

beforeEach(function (): void {
    $request = Request::create('/api/v1/employees/x', 'PATCH', server: [
        'REMOTE_ADDR' => '203.0.113.7',
        'HTTP_USER_AGENT' => str_repeat('A', 300),
    ]);
    $request->attributes->set('trace_id', '01KB7TRACE0000000000000000');
    app()->instance('request', $request);

    app()->instance(ActorResolver::class, new class implements ActorResolver
    {
        public function currentUserUlid(): ?string
        {
            return '01KB0ACTR00000000000000000';
        }

        public function currentRoles(): array
        {
            return ['ADMIN', 'CASHIER'];
        }
    });
});

/** @return list<object> */
function auditRows(): array
{
    return DB::table('aud_logs')->orderBy('id')->get()->all();
}

it('links each row to the previous one, starting from the genesis hash', function (): void {
    $logger = app(AuditLogger::class);

    $first = $logger->record('test.first');
    $second = $logger->record('test.second');

    [$row1, $row2] = auditRows();
    $head = DB::table('aud_chain_head')->first();

    expect($row1->ulid)->toBe($first)
        ->and($row2->ulid)->toBe($second)
        ->and($row1->prev_hash)->toBe(str_repeat('0', 64))
        ->and($row2->prev_hash)->toBe($row1->hash)
        ->and($row1->hash)->not->toBe($row2->hash)
        ->and($head->last_log_id)->toBe($row2->id)
        ->and($head->last_hash)->toBe($row2->hash);
});

it('stores a hash that can be recomputed from the stored row', function (): void {
    app(AuditLogger::class)->record('test.recompute', after: ['note' => 'x/ÿ'], reason: 'Because.');

    $row = (array) auditRows()[0];
    $row['occurred_at'] = new DateTimeImmutable($row['occurred_at'].'Z');
    $row['changes'] = json_decode((string) $row['changes'], true);

    expect(AuditChain::hash($row['prev_hash'], $row))->toBe($row['hash']);
});

it('redacts classified and secret fields and omits unchanged ones', function (): void {
    app(ClassificationRegistry::class)->register('employee', ['birthdate' => FieldClassification::SPI]);

    app(AuditLogger::class)->record(
        'employee.updated',
        new AuditSubject('employee', '01KB0EMP000000000000000000'),
        before: ['name' => 'Ana', 'branch' => 'MNL', 'birthdate' => '1990-01-01', 'password' => 'synthetic-old'],
        after: ['name' => 'Bea', 'branch' => 'MNL', 'birthdate' => '1991-02-02', 'password' => 'synthetic-new'],
    );

    $changes = json_decode((string) auditRows()[0]->changes, true);

    // MySQL normalises JSON key order, so compare without order.
    expect($changes)->toEqual([
        'after' => ['birthdate' => '[REDACTED]', 'name' => 'Bea', 'password' => '[REDACTED]'],
        'before' => ['birthdate' => '[REDACTED]', 'name' => 'Ana', 'password' => '[REDACTED]'],
    ]);
});

it('fills who, where and trace from the request context', function (): void {
    app(AuditLogger::class)->record(
        'employee.archived',
        new AuditSubject('employee', '01KB0EMP000000000000000000'),
        reason: 'Left the company.',
        outcome: AuditOutcome::Denied,
    );

    $row = auditRows()[0];

    expect($row->actor_user_ulid)->toBe('01KB0ACTR00000000000000000')
        ->and($row->actor_role)->toBe('ADMIN,CASHIER')
        ->and($row->ip)->toBe('203.0.113.7')
        ->and($row->user_agent)->toBe(str_repeat('A', 255))
        ->and($row->trace_id)->toBe('01KB7TRACE0000000000000000')
        ->and($row->subject_type)->toBe('employee')
        ->and($row->subject_ulid)->toBe('01KB0EMP000000000000000000')
        ->and($row->outcome)->toBe('denied')
        ->and($row->reason)->toBe('Left the company.')
        ->and($row->changes)->toBeNull()
        ->and($row->terminal_ulid)->toBeNull();
});

it('ignores a trace id that does not fit the column', function (): void {
    request()->attributes->set('trace_id', str_repeat('x', 40));

    app(AuditLogger::class)->record('test.trace');

    expect(auditRows()[0]->trace_id)->toBeNull();
});

it('truncates an overlong reason to 500 characters', function (): void {
    app(AuditLogger::class)->record('test.reason', reason: str_repeat('é', 600));

    expect(mb_strlen((string) auditRows()[0]->reason))->toBe(500);
});

it('rejects an action that is not a lowercase dotted code', function (string $action): void {
    expect(fn () => app(AuditLogger::class)->record($action))->toThrow(InvalidArgumentException::class);
})->with(['', 'Employee.Updated', 'employee updated', str_repeat('a', 65)]);

it('rejects a malformed subject', function (AuditSubject $subject): void {
    expect(fn () => app(AuditLogger::class)->record('employee.updated', $subject))->toThrow(InvalidArgumentException::class);
})->with([
    'type not a code' => [new AuditSubject('Employee Record', '01KB0EMP000000000000000000')],
    'ulid malformed' => [new AuditSubject('employee', 'not-a-ulid')],
    'dot at the end' => [new AuditSubject('settings.', null)],
]);

it('records a dotted subject type without an id (a settings group, spec 06)', function (): void {
    app(AuditLogger::class)->record('settings.updated', new AuditSubject('settings.company'));

    $row = auditRows()[0];
    expect($row->subject_type)->toBe('settings.company')
        ->and($row->subject_ulid)->toBeNull();
});

it('runs inside the caller\'s transaction', function (): void {
    try {
        DB::transaction(function (): void {
            app(AuditLogger::class)->record('test.rolled_back');
            throw new RuntimeException('business rule failed');
        });
    } catch (RuntimeException) {
    }

    expect(auditRows())->toBe([])
        ->and(DB::table('aud_chain_head')->value('last_hash'))->toBe(str_repeat('0', 64));
});
