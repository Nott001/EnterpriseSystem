<?php

declare(strict_types=1);

use Modules\Sales\Tests\Feature\Support\PosWorld;
use Tests\Support\SignsIn;

uses(SignsIn::class, PosWorld::class);

/*
| ADR 030 item 15: 100 sequential `POST /pos/sales` requests through the full HTTP kernel (middleware, validation,
| pricing, receipt number, ledger), p95 under 400 ms locally. Excluded from the default run (group "benchmark");
| run it with `make bench`. The figures go to storage/logs/pos-sale-benchmark.json for the spec report.
*/
it('completes 100 sequential sales with a p95 under 400 ms (ADR 030 item 15)', function (): void {
    config(['rate-limits.pos-sale.per_minute' => 1000]);
    $admin = $this->signInAs(['ADMIN']);
    $cashier = $this->makeUser(['CASHIER'], ['display_name' => 'Bench Cashier']);
    $world = $this->sellingProfile();
    $terminal = $this->posTerminal([$cashier], $world['profile']['id'], ['code' => 'T01']);
    $this->atTerminal($cashier, $terminal['id']);
    $this->openShift(200_000);
    $lines = [['product_id' => $world['burger']['id'], 'qty' => 2], ['product_id' => $world['fries']['id'], 'qty' => 1]];

    // One warm-up sale: autoloading and first-use caches are not what this measures.
    $this->sell($world['profile']['id'], $lines, [['method' => 'CASH', 'amount_centavos' => 30_000]], 27_400)->assertCreated();

    $times = [];
    for ($i = 0; $i < 100; $i++) {
        $start = hrtime(true);
        $this->sell($world['profile']['id'], $lines, [['method' => 'CASH', 'amount_centavos' => 30_000]], 27_400)->assertCreated();
        $times[] = (hrtime(true) - $start) / 1e6;
    }
    sort($times);
    $p95 = $times[(int) ceil(0.95 * count($times)) - 1];
    $result = [
        'requests' => count($times),
        'p50_ms' => round($times[49], 1),
        'p95_ms' => round($p95, 1),
        'max_ms' => round(end($times), 1),
        'measured_at' => gmdate('c'),
    ];
    file_put_contents(storage_path('logs/pos-sale-benchmark.json'), json_encode($result, JSON_PRETTY_PRINT)."\n");

    expect($admin)->not->toBeNull()
        ->and($p95)->toBeLessThan(400.0);
})->group('benchmark');
