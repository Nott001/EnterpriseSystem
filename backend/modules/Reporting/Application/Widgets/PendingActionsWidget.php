<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Widgets;

use Modules\Identity\Contracts\CurrentUser;
use Modules\Payroll\Contracts\PayrollReader;
use Modules\Reporting\Application\AccessReviews\AccessReviews;
use Modules\Reporting\Application\Reports\SalesScope;
use Modules\Reporting\Contracts\DashboardWidget;
use Modules\Sales\Contracts\SalesReader;
use Modules\Shared\Domain\Clock;

/**
 * Things waiting on the user, each line gated by its own permission (spec 11 §5, ADR 035 item 19): pay runs to
 * approve, a due access review and shifts open for more than 12 hours. DSARs arrive with Spec 12.
 */
final readonly class PendingActionsWidget implements DashboardWidget
{
    private const LONG_SHIFT_HOURS = 12;

    public function __construct(
        private CurrentUser $user,
        private PayrollReader $payroll,
        private AccessReviews $reviews,
        private SalesReader $sales,
        private SalesScope $scope,
        private Clock $clock,
    ) {}

    public function key(): string
    {
        return 'pending_actions';
    }

    public function permission(): string
    {
        return 'dashboard.view';
    }

    public function data(string $userUlid): array
    {
        $items = [];
        if ($this->user->can('payroll.approve') && ($n = count($this->payroll->runsInStatus('submitted'))) > 0) {
            $items[] = ['kind' => 'pay_runs_to_approve', 'count' => $n, 'href' => '/payroll'];
        }
        if ($this->user->can('audit.read') && $this->reviews->due()) {
            $items[] = ['kind' => 'access_review_due', 'count' => 1, 'href' => '/reports/access-reviews'];
        }
        if ($this->user->can('reports.sales')) {
            $terminals = $this->scope->terminals();
            $cutoff = $this->clock->now()->modify('-'.self::LONG_SHIFT_HOURS.' hours')->getTimestamp();
            $long = $terminals === [] ? 0 : count(array_filter($this->sales->openShifts($terminals), fn ($s) => (new \DateTimeImmutable($s->openedAt))->getTimestamp() <= $cutoff));
            if ($long > 0) {
                $items[] = ['kind' => 'long_open_shifts', 'count' => $long, 'href' => '/reports/sales/readings'];
            }
        }

        return ['items' => $items];
    }
}
