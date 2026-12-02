<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Payroll\Contracts\PayrollReader;
use Modules\Reporting\Domain\BusinessDate;
use Modules\Reporting\Tests\Feature\Support\DemoDataset;
use Modules\Sales\Contracts\SalesReader;
use Tests\Support\SignsIn;

uses(SignsIn::class, DemoDataset::class)->group('acceptance');

// Spec 11 §7, first criterion (ADR 035 item 20): on the seeded dataset every report's totals equal the source
// modules' totals, and the nightly reconciliation finds nothing.

it('reconciles every report with the source modules on the 90-day dataset', function (): void {
    $this->buildDemoDataset();
    $sales = app(SalesReader::class);
    $payroll = app(PayrollReader::class);

    $dataset = DB::table('pos_sales')->selectRaw("COUNT(*) AS n, SUM(status = 'voided') AS voided")->first();
    expect((int) $dataset->n)->toBe(1_500)
        ->and((int) $dataset->voided)->toBeGreaterThan(15)
        ->and(DB::table('pos_refunds')->count())->toBeGreaterThan(20)
        ->and(DB::table('pay_runs')->where('status', 'released')->count())->toBe(6);

    foreach ([['2026-09-01', '2026-11-29'], ['2026-09-01', '2026-09-30'], ['2026-10-01', '2026-10-31'], ['2026-11-16', '2026-11-29']] as [$from, $to]) {
        [$fromUtc, $toUtc] = BusinessDate::utcBounds($from, $to, 'Asia/Manila');
        $source = $sales->totals($fromUtc, $toUtc);
        $q = "filter[from]={$from}&filter[to]={$to}";
        $totals = fn (string $report) => $this->getJson("/api/v1/reports/sales/{$report}?{$q}")->assertOk()->json('meta.totals');
        $label = "{$from}..{$to}";

        foreach (['daily', 'by-profile', 'by-cashier', 'by-terminal'] as $report) {
            expect(array_intersect_key($totals($report), $source))->toEqual($source, "{$report} {$label}");
        }
        foreach (['by-product', 'by-page'] as $report) {
            $t = $totals($report);
            expect([$t['net_centavos'], $t['gross_centavos'], $t['discount_centavos'], $t['refund_centavos']])
                ->toBe([$source['net_centavos'], $source['gross_centavos'], $source['discount_centavos'], $source['refund_centavos']], "{$report} {$label}");
        }
        expect($totals('discounts')['discount_centavos'])->toBe($source['discount_centavos'], "discounts {$label}")
            ->and($totals('payments')['amount_centavos'])->toBe($source['net_centavos'], "payments {$label}")
            ->and(array_intersect_key($totals('voids-refunds'), ['void_count' => 0, 'refund_count' => 0, 'refund_centavos' => 0]))
            ->toEqual(['void_count' => $source['void_count'], 'refund_count' => $source['refund_count'], 'refund_centavos' => $source['refund_centavos']], "voids {$label}")
            ->and($totals('heatmap'))->toEqual(['sale_count' => $source['sale_count'], 'net_centavos' => $source['net_centavos']], "heatmap {$label}")
            ->and($this->getJson("/api/v1/reports/sales/transactions?{$q}")->json('meta.page.total'))->toBe($source['sale_count'] + $source['void_count'], "transactions {$label}");
    }

    $this->flushSession();
    $this->signInAs(['AUDITOR']); // reports.payroll
    foreach ($this->demoRuns as $runId) {
        $run = $payroll->run($runId);
        $register = $this->getJson("/api/v1/reports/payroll/register?run_id={$runId}")->assertOk()->json('meta.totals');
        expect([$register['entries'], $register['gross_centavos'], $register['net_centavos']])->toBe([$run->headcount, $run->grossCentavos, $run->netCentavos]);
    }
    foreach (['2026-08', '2026-09', '2026-10', '2026-11'] as $month) {
        $remit = $payroll->remittance("{$month}-01", (new DateTimeImmutable("{$month}-01"))->format('Y-m-t'));
        expect($this->getJson("/api/v1/reports/payroll/remittances?month={$month}")->assertOk()->json('meta.totals'))->toMatchArray([
            'entries' => $remit->entries, 'gross_centavos' => $remit->grossCentavos, 'sss_centavos' => $remit->sssCentavos,
            'philhealth_centavos' => $remit->philhealthCentavos, 'pagibig_centavos' => $remit->pagibigCentavos, 'tax_centavos' => $remit->taxCentavos,
            'net_centavos' => $remit->netCentavos,
        ]);
    }
    $year = $payroll->remittance('2026-01-01', '2026-12-31');
    expect($this->getJson('/api/v1/reports/payroll/ytd?year=2026')->json('meta.totals'))->toMatchArray([
        'entries' => $year->entries, 'gross_centavos' => $year->grossCentavos, 'tax_centavos' => $year->taxCentavos,
    ]);

    for ($day = new DateTimeImmutable('2026-09-01'); $day->format('Y-m-d') <= '2026-11-29'; $day = $day->modify('+1 day')) {
        $this->artisan('reporting:reconcile', ['--date' => $day->format('Y-m-d')])->assertSuccessful();
    }
});
