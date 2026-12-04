<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Modules\Privacy\Tests\Support\FakePrivacyNotices;
use Modules\Reporting\Tests\Feature\Support\SalesScenario;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class, SalesScenario::class, PayrollApi::class);

// Spec 11 §5, ADR 035 item 19.

beforeEach(function (): void {
    FakePrivacyNotices::bind();
});

/** @return array<string, array<string, mixed>> key => data */
function widgets(object $test): array
{
    return collect($test->getJson('/api/v1/dashboard')->assertOk()->json('data'))->mapWithKeys(fn ($w) => [$w['key'] => $w['data']])->all();
}

it('shows sales widgets within the supervisor\'s terminals, and none to roles without reports.sales', function (): void {
    $this->startScenario('2026-11-02T16:30:00Z');
    $this->scriptedSales(); // the clock ends on Thursday 5 Nov
    $this->clock->advance('-36 hours -30 minutes'); // back to Tuesday 3 Nov, noon in Manila

    $this->flushSession();
    $this->signInAs(['ADMIN']);
    $admin = widgets($this);
    expect($admin['today_sales'])->toMatchArray(['date' => '2026-11-03', 'sale_count' => 2, 'net_centavos' => 21_500, 'avg_ticket_centavos' => 10_750, 'last_week_net_centavos' => 0])
        ->and(array_column($admin['top_products']['items'], 'name'))->toBe(['Fries', 'Burger']);

    $this->flushSession();
    $this->signInExisting($this->supervisor); // T01 only
    $sup = widgets($this);
    expect($sup['today_sales'])->toMatchArray(['sale_count' => 1, 'net_centavos' => 11_500, 'open_shifts' => 1]);

    $this->flushSession();
    $this->signInAs(['HR']);
    expect(widgets($this))->not->toHaveKeys(['today_sales', 'sales_month', 'top_products', 'payroll_status']);
});

it('charts this month: net per day, product share and payment methods (ADR 040 item 4)', function (): void {
    $this->startScenario('2026-11-02T16:30:00Z');
    $this->scriptedSales(); // the clock ends on Thursday 5 Nov

    $this->flushSession();
    $this->signInAs(['ADMIN']);
    $month = widgets($this)['sales_month'];

    expect($month)->toMatchArray(['from' => '2026-11-01', 'to' => '2026-11-05', 'previous_net_centavos' => 0])
        ->and(array_column($month['days'], 'date'))->toBe(['2026-11-01', '2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05'])
        ->and(array_sum(array_column($month['days'], 'net_centavos')))->toBe($month['net_centavos'])
        ->and(array_sum(array_column($month['products'], 'net_centavos')))->toBe($month['net_centavos'])
        ->and(count($month['products']))->toBeLessThanOrEqual(6)
        ->and($month['payment_methods'])->not->toBeEmpty()
        ->and($month['payment_methods'][0])->toHaveKeys(['method', 'count', 'amount_centavos']);
});

it('lists pending actions by permission: runs to approve, a due access review, long open shifts', function (): void {
    $this->signInAs(['ACCOUNTING']);
    $this->submittedRun();
    $this->flushSession();

    $this->signInAs(['ACCOUNTING']);
    $w = widgets($this);
    expect($w['pending_actions']['items'])->toBe([['kind' => 'pay_runs_to_approve', 'count' => 1, 'href' => '/payroll']])
        ->and($w['payroll_status']['awaiting_my_approval'])->toBe(1)
        ->and($w['payroll_status']['runs'])->toBeArray();

    $this->flushSession();
    $this->signInAs(['ADMIN']);
    expect(widgets($this)['pending_actions']['items'])->toBe([['kind' => 'access_review_due', 'count' => 1, 'href' => '/reports/access-reviews']])
        ->and(widgets($this)['payroll_status']['awaiting_my_approval'])->toBeNull();
});

it('does not count a run as waiting for the approval of whoever prepared, submitted or edited it (ADR 042)', function (): void {
    $preparer = $this->signInAs(['ACCOUNTING']);
    $this->submittedRun();
    $this->flushSession();

    $this->signInExisting($preparer);
    $w = widgets($this);
    expect($w['payroll_status']['awaiting_my_approval'])->toBe(0)
        ->and(collect($w['pending_actions']['items'])->pluck('kind')->all())->not->toContain('pay_runs_to_approve');
});

it('reports headcount from the projection', function (): void {
    DB::table('rpt_headcount_daily')->insert([
        ['date' => '2026-11-01', 'department_ulid' => '01KB0DEP000000000000000001', 'status' => 'regular', 'headcount' => 5, 'hires' => 1, 'separations' => 0],
        ['date' => '2026-11-02', 'department_ulid' => '01KB0DEP000000000000000001', 'status' => 'regular', 'headcount' => 4, 'hires' => 0, 'separations' => 1],
    ]);
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-11-03T04:00:00Z')));
    $this->signInAs(['HR']);
    expect(widgets($this)['headcount'])->toBe(['as_of' => '2026-11-02', 'active' => 4, 'hires' => 1, 'separations' => 1]);
});
