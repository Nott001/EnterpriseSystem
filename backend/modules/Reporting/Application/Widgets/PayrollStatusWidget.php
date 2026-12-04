<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Widgets;

use Modules\Identity\Contracts\CurrentUser;
use Modules\Payroll\Contracts\PayrollReader;
use Modules\Reporting\Application\Reports\ReportQuery;
use Modules\Reporting\Contracts\DashboardWidget;
use Modules\Shared\Domain\Clock;

/** The current period's run per payroll group, and runs waiting for the user's approval (spec 11 §5, ADR 035 item 19). */
final readonly class PayrollStatusWidget implements DashboardWidget
{
    private const GROUPS = ['SEMI_MONTHLY', 'MONTHLY'];

    public function __construct(private PayrollReader $payroll, private CurrentUser $user, private Clock $clock) {}

    public function key(): string
    {
        return 'payroll_status';
    }

    public function permission(): string
    {
        return 'reports.payroll';
    }

    public function data(string $userUlid): array
    {
        $today = ReportQuery::today($this->clock);
        $runs = [];
        foreach (self::GROUPS as $group) {
            $run = $this->payroll->runForDate($group, $today);
            if ($run !== null) {
                $runs[] = ['id' => $run->ulid, 'payroll_group' => $group, 'period_code' => $run->periodCode, 'pay_date' => $run->payDate,
                    'status' => $run->status, 'headcount' => $run->headcount, 'gross_centavos' => $run->grossCentavos, 'net_centavos' => $run->netCentavos];
            }
        }

        return [
            'runs' => $runs,
            // Only an approver is waiting on anything (spec 10 §5).
            'awaiting_my_approval' => $this->user->can('payroll.approve') ? count($this->payroll->runsAwaitingDecisionBy($userUlid)) : null,
        ];
    }
}
