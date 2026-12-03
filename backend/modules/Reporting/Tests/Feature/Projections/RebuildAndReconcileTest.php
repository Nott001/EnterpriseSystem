<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Reporting\Infrastructure\Listeners\ProjectSale;
use Modules\Reporting\Tests\Feature\Support\SalesScenario;
use Modules\Sales\Contracts\Events\SaleCompleted;
use Modules\Shared\Domain\Ulid;
use Tests\Support\SignsIn;

uses(SignsIn::class, SalesScenario::class);

// Spec 11 §2 and acceptance criterion 2 (ADR 035 items 5, 6 and 8).

/** @return array<string, list<array<string, mixed>>> */
function projectionSnapshot(): array
{
    $tables = ['rpt_sales_daily', 'rpt_sales_product_daily', 'rpt_sales_discount_daily', 'rpt_sales_payment_daily', 'rpt_payroll_entries', 'rpt_processed_events'];
    $out = [];
    foreach ($tables as $table) {
        $columns = array_values(array_diff(DB::getSchemaBuilder()->getColumnListing($table), ['processed_at']));
        $out[$table] = DB::table($table)->orderBy($columns[0])->orderBy($columns[1])->orderBy($columns[2] ?? $columns[1])->orderBy($columns[3] ?? $columns[1])
            ->get($columns)->map(fn ($r) => (array) $r)->all();
    }

    return $out;
}

beforeEach(function (): void {
    $this->startScenario();
    $this->facts = $this->scriptedSales();
});

it('rebuilds exactly the rows the live listeners wrote, and skips a late event for a rebuilt sale', function (): void {
    $live = projectionSnapshot();
    expect($live['rpt_sales_daily'])->not->toBeEmpty();

    $this->artisan('reporting:rebuild', ['projection' => 'all', '--from' => '2026-11-01', '--to' => '2026-11-06'])->assertSuccessful();
    expect(projectionSnapshot())->toBe($live);

    foreach (['rpt_sales_daily', 'rpt_sales_product_daily', 'rpt_sales_discount_daily', 'rpt_sales_payment_daily', 'rpt_processed_events'] as $table) {
        DB::table($table)->delete();
    }
    $this->artisan('reporting:rebuild', ['projection' => 'sales', '--from' => '2026-11-01', '--to' => '2026-11-06'])->assertSuccessful();
    expect(projectionSnapshot())->toBe($live);

    app(ProjectSale::class)->handle(new SaleCompleted(new Ulid(strtoupper((string) Str::ulid())), new DateTimeImmutable, $this->facts['kept'], 'x',
        $this->t1['id'], 'x', $this->cashier1->ulid, $this->world['profile']['id'], 0, '2026-11-02T16:30:00Z'));
    expect(projectionSnapshot())->toBe($live);
});

it('refuses bad arguments', function (): void {
    $this->artisan('reporting:rebuild', ['projection' => 'stock'])->assertExitCode(2);
    $this->artisan('reporting:rebuild', ['projection' => 'sales', '--from' => '2026-11-10', '--to' => '2026-11-01'])->assertExitCode(2);
    $this->artisan('reporting:rebuild', ['projection' => 'sales', '--from' => '2026-02-30'])->assertExitCode(2);
});

it('reconciles a clean day and flags a tampered one', function (): void {
    Log::spy();
    $this->artisan('reporting:reconcile', ['--date' => '2026-11-03'])->assertSuccessful();
    $this->artisan('reporting:reconcile', ['--date' => '2026-11-05'])->assertSuccessful();
    expect(DB::table('aud_logs')->where('action', 'reporting.reconciled')->where('outcome', 'success')->count())->toBe(2);

    DB::table('rpt_sales_daily')->where('date', '2026-11-03')->limit(1)->update(['net_centavos' => DB::raw('net_centavos + 1')]);
    $this->artisan('reporting:reconcile', ['--date' => '2026-11-03'])->assertExitCode(1);

    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context) => $message === 'reporting.reconciliation_mismatch'
        && $context['mismatches']['sales.net_centavos']['projection'] === $context['mismatches']['sales.net_centavos']['source'] + 1)->once();
    expect(DB::table('aud_logs')->where('action', 'reporting.reconciled')->where('outcome', 'failed')->count())->toBe(1);
});
