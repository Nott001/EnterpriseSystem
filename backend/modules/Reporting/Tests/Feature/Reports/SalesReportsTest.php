<?php

declare(strict_types=1);

use Modules\Reporting\Application\Reports\SalesReports;
use Modules\Reporting\Domain\BusinessDate;
use Modules\Reporting\Tests\Feature\Support\SalesScenario;
use Modules\Sales\Contracts\SalesReader;
use Tests\Support\SignsIn;

uses(SignsIn::class, SalesScenario::class);

// Spec 11 §3.3 and §6, ADR 035 items 3, 9, 10 and 11.

const NOV = 'filter[from]=2026-11-01&filter[to]=2026-11-30';

beforeEach(function (): void {
    $this->startScenario();
    $this->facts = $this->scriptedSales();
    $this->flushSession();
});

it('matches the source totals in the daily summary and derives net after refunds and the average ticket', function (): void {
    $this->signInAs(['ADMIN']);
    [$from, $to] = BusinessDate::utcBounds('2026-11-01', '2026-11-30', 'Asia/Manila');
    $source = app(SalesReader::class)->totals($from, $to);

    $meta = $this->getJson('/api/v1/reports/sales/daily?'.NOV)->assertOk()->assertJsonCount(2, 'data')->json('meta');
    expect(array_intersect_key($meta['totals'], $source))->toEqual($source)
        ->and($meta['totals']['sale_count'])->toBe(2)
        ->and($meta['totals']['net_centavos'])->toBe(21_500)
        ->and($meta['totals']['net_after_refunds_centavos'])->toBe(21_500 - $source['refund_centavos'])
        ->and($meta['totals']['average_ticket_centavos'])->toBe(10_750)
        ->and($meta['range'])->toBe(['preset' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30']);
});

it('gives shares that add up to the whole, and pages with a totals row', function (): void {
    $this->signInAs(['ADMIN']);
    $byProduct = $this->getJson('/api/v1/reports/sales/by-product?'.NOV.'&sort=-net_centavos')->assertOk()->json();
    expect(array_column($byProduct['data'], 'sku'))->toBe(['FRIES', 'BURGER'])
        ->and(abs(array_sum(array_column($byProduct['data'], 'share_ppm')) - 1_000_000))->toBeLessThanOrEqual(count($byProduct['data']));

    $this->getJson('/api/v1/reports/sales/by-terminal?'.NOV.'&page[size]=1')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.page.total', 2)->assertJsonPath('meta.totals.net_centavos', 21_500);
    $heatmap = $this->getJson('/api/v1/reports/sales/heatmap?'.NOV)->assertOk()->assertJsonCount(7, 'data')->assertJsonPath('meta.totals.sale_count', 2)->json('data');
    // Both sales were on Tuesday 3 Nov, at 00:30 Manila time.
    expect($heatmap[1])->toMatchArray(['weekday' => 2, 'sale_count' => 2, 'h00' => 2, 'h01' => 0]);
    $this->getJson('/api/v1/reports/sales/payments?'.NOV)->assertOk()->assertJsonPath('meta.totals.amount_centavos', 21_500);
    $this->getJson('/api/v1/reports/sales/voids-refunds?'.NOV)->assertOk()->assertJsonPath('meta.totals.void_count', 1)
        ->assertJsonPath('meta.totals.refund_count', 1)->assertJsonPath('data.0.authorized_by_name', 'Sup One');
    $this->getJson('/api/v1/reports/sales/payments?'.NOV.'&filter[view]=lines')->assertStatus(400);
});

it('masks senior and PWD references on screen, even for an Admin', function (): void {
    $this->signInAs(['ADMIN']);
    $rows = $this->getJson('/api/v1/reports/sales/discounts?'.NOV.'&filter[view]=lines&filter[discount]=T_SCPWD')->assertOk()->json('data');
    expect($rows)->toHaveCount(1)->and(json_encode($rows))->not->toContain('OSCA-0012345')
        ->and($rows[0]['reference'])->toBe('•••-•••-345');
});

it('limits a supervisor to the assigned terminals in every sales report', function (): void {
    $this->signInExisting($this->supervisor); // assigned to T01 only
    $this->getJson('/api/v1/reports/sales/daily?'.NOV)->assertOk()->assertJsonPath('meta.totals.net_centavos', 11_500);
    $this->getJson('/api/v1/reports/sales/by-terminal?'.NOV)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.terminal_code', 'T01');
    $this->getJson('/api/v1/reports/sales/by-product?'.NOV)->assertOk()->assertJsonPath('meta.totals.qty', 2);
    $this->getJson('/api/v1/reports/sales/payments?'.NOV)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.method', 'CASH');
    $this->getJson('/api/v1/reports/sales/discounts?'.NOV)->assertOk()->assertJsonPath('meta.totals.line_count', 2);
    $this->getJson('/api/v1/reports/sales/heatmap?'.NOV)->assertOk()->assertJsonPath('meta.totals.sale_count', 1);
    $codes = fn (string $report) => array_unique(array_column($this->getJson("/api/v1/reports/sales/{$report}?".NOV)->assertOk()->json('data'), 'terminal_code'));
    expect($codes('transactions'))->toBe(['T01'])->and($codes('voids-refunds'))->toBe(['T01']);

    foreach (array_keys(SalesReports::REPORTS) as $report) {
        $this->getJson("/api/v1/reports/sales/{$report}?".NOV.'&filter[terminal]='.$this->t2['id'])
            ->assertForbidden()->assertJsonPath('code', 'TERMINAL_OUT_OF_SCOPE');
    }
    $this->getJson("/api/v1/pos/sales/{$this->facts['t2sale']}")->assertNotFound();
});

it('gives a supervisor with no terminals empty reports', function (): void {
    $this->signInExisting($this->makeUser(['TEST_SUPERVISOR']));
    foreach (array_keys(SalesReports::REPORTS) as $report) {
        $body = $this->getJson("/api/v1/reports/sales/{$report}?".NOV)->assertOk()->json();
        expect(array_sum(array_map(fn ($v) => is_int($v) ? $v : 0, $body['meta']['totals'])))->toBe(0, $report);
    }
});

it('is closed to roles without reports.sales', function (): void {
    $this->signInExisting($this->cashier1);
    $this->getJson('/api/v1/reports/sales/daily')->assertForbidden();
});
