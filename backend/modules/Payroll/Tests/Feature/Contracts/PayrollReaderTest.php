<?php

declare(strict_types=1);

use Modules\Payroll\Contracts\PayrollReader;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

it('reads released runs, entries, lines, payslips, YTD and remittance totals (spec 10 §8)', function (): void {
    $this->signInAs(['PAYROLL_OFFICER']);
    $run = $this->submittedRun();
    $draft = $this->createRun('2026-12-A')->json('data');
    $this->approveAndRelease($run['id'], $this->makeUser(['PAYROLL_APPROVER']));
    $reader = app(PayrollReader::class);

    $summary = $reader->run($run['id']);
    expect($summary?->status)->toBe('released')->and($summary?->periodCode)->toBe('2026-11-A')->and($summary?->ruleSetCode)->toBe('PH_2025')
        ->and($summary?->releasedAt)->not->toBeNull()
        ->and($reader->run($draft['id'])?->status)->toBe('draft')
        ->and($reader->run('01KB0PN0000000000000000999'))->toBeNull();

    $released = $reader->releasedRuns('2026-11-01', '2026-12-31');
    expect(array_map(fn ($r) => $r->ulid, $released))->toBe([$run['id']]);

    $entries = $reader->entries($run['id']);
    expect($entries)->toHaveCount(1)->and($entries[0]->employeeUlid)->toBe($this->payrollAna->ulid)
        ->and($entries[0]->netCentavos)->toBe($summary?->netCentavos);
    $lines = $reader->lines($entries[0]->ulid);
    expect($lines[0]->code)->toBe('BASIC')->and(array_column(array_map(fn ($l) => (array) $l, $lines), 'kind'))->toContain('loan', 'savings', 'tax');

    $slips = $reader->payslipsOf($this->payrollAna->ulid);
    expect($slips)->toHaveCount(1)->and($slips[0]->payslipNo)->toBe('PS-2026-11-A-'.$this->payrollAna->employee_no);

    $ytd = $reader->yearToDate($this->payrollAna->ulid, '2026-12-31');
    $remit = $reader->remittance('2026-11-01', '2026-11-30');
    expect($ytd->grossCentavos)->toBe($entries[0]->grossCentavos)->and($ytd->entries)->toBe(1)
        ->and($remit->sssCentavos)->toBe($entries[0]->sssCentavos)->and($remit->taxCentavos)->toBe($entries[0]->taxCentavos)
        ->and($reader->remittance('2026-12-01', '2026-12-31')->entries)->toBe(0);
});
