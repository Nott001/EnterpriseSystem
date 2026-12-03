<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Reporting\Contracts\DashboardWidgetRegistry;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

// Spec 11 §7: a 1-year daily summary and sales by product answer in under 1 s on indexed plans, and each widget in
// under 200 ms. Timings are in the benchmark group (ADR 030 item 15: `make bench`); the plans are checked always.

const PERF_TERMINALS = ['01KB0TRM000000000000000001', '01KB0TRM000000000000000002', '01KB0TRM000000000000000003'];

const PERF_PROFILES = ['01KB0PRF000000000000000001', '01KB0PRF000000000000000002'];

/** Two years of projection rows ending 30 Nov 2026: 3 terminals × 2 profiles × 5 cashiers a day, and 60 products a profile. */
function seedYearOfProjections(int $days = 730): void
{
    $end = new DateTimeImmutable('2026-11-30');
    $daily = [];
    $products = [];
    for ($d = 0; $d < $days; $d++) {
        $date = $end->modify("-{$d} days")->format('Y-m-d');
        foreach (PERF_TERMINALS as $t => $terminal) {
            foreach (PERF_PROFILES as $p => $profile) {
                for ($c = 1; $c <= 5; $c++) {
                    $daily[] = ['date' => $date, 'terminal_ulid' => $terminal, 'profile_ulid' => $profile, 'cashier_user_ulid' => sprintf('01KB0CSH%018d', $c),
                        'terminal_code' => 'T0'.($t + 1), 'profile_name' => 'Profile '.($p + 1), 'cashier_name' => "Cashier {$c}",
                        'sale_count' => 20, 'qty' => 40, 'gross_centavos' => 200_000, 'discount_centavos' => 5_000, 'net_centavos' => 195_000,
                        'vatable_centavos' => 174_107, 'vat_centavos' => 20_893, 'vat_exempt_centavos' => 0, 'void_count' => 0, 'void_centavos' => 0,
                        'refund_count' => 0, 'refund_centavos' => 0];
                }
                if ($d < 400) {
                    for ($i = 1; $i <= 60; $i++) {
                        $products[] = ['date' => $date, 'terminal_ulid' => $terminal, 'profile_ulid' => $profile, 'product_ulid' => sprintf('01KB0PRD%018d', $p * 100 + $i),
                            'sku' => "SKU-{$p}-{$i}", 'name' => "Product {$p}-{$i}", 'page_name' => 'Page '.($i % 4), 'qty' => 3, 'gross_centavos' => 30_000,
                            'discount_centavos' => 0, 'net_centavos' => 30_000, 'refund_qty' => 0, 'refund_centavos' => 0];
                    }
                }
            }
        }
        if (count($products) >= 4_000) {
            DB::table('rpt_sales_product_daily')->insert($products);
            $products = [];
        }
    }
    foreach (array_chunk($daily, 2_000) as $chunk) {
        DB::table('rpt_sales_daily')->insert($chunk);
    }
    if ($products !== []) {
        DB::table('rpt_sales_product_daily')->insert($products);
    }
    DB::statement('ANALYZE TABLE rpt_sales_daily, rpt_sales_product_daily');
}

/** @return list<array<string, mixed>> */
function explainRows(string $sql, array $bindings): array
{
    return array_map(fn ($r) => (array) $r, DB::select('EXPLAIN '.$sql, $bindings));
}

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-11-30T04:00:00Z')));
});

it('reads a month of the projections through their primary keys, not a table scan', function (): void {
    seedYearOfProjections(120);
    $month = ['2026-11-01', '2026-11-30'];
    $plans = [
        ...explainRows('SELECT date, SUM(net_centavos) FROM rpt_sales_daily WHERE date BETWEEN ? AND ? GROUP BY date', $month),
        ...explainRows('SELECT product_ulid, SUM(net_centavos) FROM rpt_sales_product_daily WHERE date BETWEEN ? AND ? AND terminal_ulid IN (?) GROUP BY product_ulid', [...$month, PERF_TERMINALS[0]]),
        ...explainRows('SELECT SUM(net_centavos) FROM rpt_sales_daily WHERE date BETWEEN ? AND ? AND cashier_user_ulid = ?', ['2026-01-01', '2026-11-30', '01KB0CSH000000000000000001']),
    ];
    foreach ($plans as $plan) {
        expect($plan['key'])->not->toBeNull(json_encode($plan))->and($plan['type'])->not->toBe('ALL');
    }
});

it('answers a 1-year daily summary and sales by product in under a second, and each widget in under 200 ms', function (): void {
    seedYearOfProjections();
    $this->signInAs(['ADMIN']);
    $year = 'filter[from]=2025-12-01&filter[to]=2026-11-30';
    foreach (['daily', 'by-product', 'by-terminal'] as $report) {
        $this->getJson("/api/v1/reports/sales/{$report}?{$year}")->assertOk(); // warm-up
        $start = hrtime(true);
        $this->getJson("/api/v1/reports/sales/{$report}?{$year}")->assertOk();
        $ms = (hrtime(true) - $start) / 1e6;
        expect($ms)->toBeLessThan(1000.0, "{$report}: {$ms} ms");
    }

    $identity = app(CurrentUser::class)->identity();
    foreach (app(DashboardWidgetRegistry::class)->visibleTo($identity->permissions) as $widget) {
        $start = hrtime(true);
        $widget->data($identity->ulid);
        $ms = (hrtime(true) - $start) / 1e6;
        expect($ms)->toBeLessThan(200.0, "{$widget->key()}: {$ms} ms");
    }
})->group('benchmark');
