<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Audit\Contracts\AuditTrailExport;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:VAL-06');

// ADR 035 item 15: the audit trail as rows for the export pipeline, same columns as the old CSV.

it('counts and streams audit rows for the viewer filters', function (): void {
    $this->signInAs(['AUDITOR']);
    app(AuditLogger::class)->record('employee.updated', new AuditSubject('employee', '01KB0EMP000000000000000001'), [], [], '=HYPERLINK("x")');
    $export = app(AuditTrailExport::class);
    $rows = [];
    $export->each(['action' => 'employee.updated'], function (array $row) use (&$rows): void {
        $rows[] = $row;
    });

    expect($export->columns())->toHaveCount(12)
        ->and($export->count(['action' => 'employee.updated']))->toBe(1)
        ->and($rows[0][5])->toBe('employee.updated')
        ->and($rows[0][11])->toBe('=HYPERLINK("x")') // raw: the pipeline guards cells
        ->and($export->count(['actor' => 'nobody.here']))->toBe(0)
        ->and(fn () => $export->count(['from' => 'not a date']))->toThrow(ValidationException::class);
});
