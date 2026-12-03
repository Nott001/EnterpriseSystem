<?php

declare(strict_types=1);

use Modules\Payroll\Domain\Engine\LineKind;
use Modules\Payroll\Domain\Runs\LineOrder;
use Modules\Payroll\Domain\Runs\PayslipNumber;
use Modules\Payroll\Domain\Runs\RunStatus;
use Modules\Payroll\Domain\Runs\SegregationOfDuties;

it('lets only someone outside the run approve it (ADR 034 item 5)', function (): void {
    expect(SegregationOfDuties::allows('APPROVER', 'OFFICER', 'OFFICER', ['OFFICER']))->toBeTrue()
        ->and(SegregationOfDuties::allows('OFFICER', 'OFFICER', 'OFFICER', []))->toBeFalse()
        ->and(SegregationOfDuties::allows('APPROVER', 'OFFICER', 'APPROVER', []))->toBeFalse()
        ->and(SegregationOfDuties::allows('APPROVER', 'OFFICER', null, ['APPROVER']))->toBeFalse();
});

it('numbers payslips by period and employee number', function (): void {
    expect(PayslipNumber::for('2026-11-A', 'EMP-0007'))->toBe('PS-2026-11-A-EMP-0007');
});

it('orders lines by kind band, earnings first and other deductions last', function (): void {
    $sorts = array_map(fn (LineKind $k) => LineOrder::sort($k, LineOrder::MAX_PER_KIND - 1), LineKind::cases());
    $sorted = $sorts;
    sort($sorted);

    expect(LineOrder::sort(LineKind::Earning, 0))->toBe(0)
        ->and(LineOrder::sort(LineKind::Adjustment, 0))->toBeGreaterThan(LineOrder::sort(LineKind::Earning, LineOrder::MAX_PER_KIND - 1))
        ->and(count(array_unique($sorts)))->toBe(7);
});

it('allows input edits in draft and computed only', function (): void {
    expect(array_map(fn (RunStatus $s) => $s->isEditable(), RunStatus::cases()))->toBe([true, true, false, false, false]);
});
