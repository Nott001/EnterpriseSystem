<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Reporting\Application\Projections\SalesProjection;
use Modules\Reporting\Infrastructure\Listeners\ProjectSale;
use Modules\Sales\Contracts\Events\SaleCompleted;
use Modules\Sales\Tests\Feature\Support\PosWorld;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Modules\Shared\Domain\Ulid;
use Tests\Support\SignsIn;

uses(SignsIn::class, PosWorld::class);

// Spec 11 §2: sales projections fed by the POS events, idempotent, on Manila dates (ADR 035 items 2–5).

beforeEach(function (): void {
    $this->clock = new FrozenClock(new DateTimeImmutable('2026-11-02T16:30:00Z')); // Tuesday 3 Nov, 00:30 in Manila
    $this->app->instance(Clock::class, $this->clock);
    $this->admin = $this->signInAs(['ADMIN']);
    $this->cashier = $this->makeUser(['CASHIER'], ['display_name' => 'Cash One']);
    $this->supervisor = $this->makeUser(['TEST_SUPERVISOR']);
    $this->world = $this->sellingProfile();
    $this->terminal = $this->posTerminal([$this->cashier, $this->supervisor], $this->world['profile']['id'], ['code' => 'T01']);
    $this->atTerminal($this->cashier, $this->terminal['id']);
    $this->openShift(0)->assertCreated();
    $this->sellBurger = fn () => $this->sell($this->world['profile']['id'], [['product_id' => $this->world['burger']['id'], 'qty' => 1]],
        [['method' => 'CASH', 'amount_centavos' => 20_000]], 11_200)->assertCreated()->json('data.sale_id');
});

function dailyRows(): array
{
    return DB::table('rpt_sales_daily')->orderBy('date')->get(['date', 'sale_count', 'net_centavos', 'void_count', 'void_centavos', 'refund_count', 'refund_centavos'])
        ->map(fn ($r) => (array) $r)->all();
}

it('projects a sale on its Manila date, once, when the event comes twice', function (): void {
    $sale = ($this->sellBurger)();
    app(ProjectSale::class)->handle(new SaleCompleted(new Ulid(strtoupper((string) Str::ulid())), new DateTimeImmutable, $sale, 'T01-00000001',
        $this->terminal['id'], 'x', $this->cashier->ulid, $this->world['profile']['id'], 11_200, '2026-11-02T16:30:00Z'));

    expect(dailyRows())->toBe([['date' => '2026-11-03', 'sale_count' => 1, 'net_centavos' => 11_200, 'void_count' => 0, 'void_centavos' => 0, 'refund_count' => 0, 'refund_centavos' => 0]])
        ->and(DB::table('rpt_sales_payment_daily')->first())->toMatchArray(['method' => 'CASH', 'payment_count' => 1, 'amount_centavos' => 11_200])
        ->and(DB::table('rpt_sales_product_daily')->value('sku'))->toBe('BURGER')
        ->and(DB::table('rpt_processed_events')->where('event_ulid', $sale)->pluck('listener')->all())->toBe(['sales.completed']);
});

it('reverses a void on the sale date and counts a later refund on the refund date', function (): void {
    $voided = ($this->sellBurger)();
    $kept = ($this->sellBurger)();
    $auth = $this->authorize($this->supervisor, 'void', ['sale_id' => $voided])->json('data.id');
    $this->postJson("/api/v1/pos/sales/{$voided}/void", ['reason' => 'Wrong order', 'authorization_id' => $auth], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    $this->clock->advance('+2 days');
    $this->atTerminal($this->cashier, $this->terminal['id']);
    $auth = $this->authorize($this->supervisor, 'refund', ['sale_id' => $kept])->json('data.id');
    $this->postJson("/api/v1/pos/sales/{$kept}/refunds", ['lines' => [['line_no' => 1, 'qty' => 1]], 'method' => 'CASH', 'reason' => 'Cold', 'authorization_id' => $auth],
        ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    expect(dailyRows())->toBe([
        ['date' => '2026-11-03', 'sale_count' => 1, 'net_centavos' => 11_200, 'void_count' => 1, 'void_centavos' => 11_200, 'refund_count' => 0, 'refund_centavos' => 0],
        ['date' => '2026-11-05', 'sale_count' => 0, 'net_centavos' => 0, 'void_count' => 0, 'void_centavos' => 0, 'refund_count' => 1, 'refund_centavos' => 11_200],
    ])->and(DB::table('rpt_sales_payment_daily')->where('date', '2026-11-03')->value('payment_count'))->toBe(1)
        ->and(DB::table('rpt_sales_product_daily')->orderBy('date')->get(['date', 'qty', 'refund_qty'])->map(fn ($r) => (array) $r)->all())->toBe([
            ['date' => '2026-11-03', 'qty' => 1, 'refund_qty' => 0],
            ['date' => '2026-11-05', 'qty' => 0, 'refund_qty' => 1],
        ]);
});

it('leaves a void for a retry while its sale is not projected yet (ADR 035 item 4)', function (): void {
    $sale = ($this->sellBurger)();
    DB::table('rpt_processed_events')->delete();
    DB::table('rpt_sales_daily')->delete();

    expect(fn () => app(SalesProjection::class)->voided($sale))
        ->toThrow(RuntimeException::class, 'is not projected yet')
        ->and(DB::table('rpt_processed_events')->count())->toBe(0);
});
