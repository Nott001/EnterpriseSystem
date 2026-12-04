<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Modules\Sales\Contracts\SalesQuery;
use Modules\Sales\Contracts\SalesReader;
use Modules\Sales\Tests\Feature\Support\PosWorld;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class, PosWorld::class);

// Spec 11 report queries on SalesReader (ADR 035 item 9): paged rows with totals over the whole filtered set.

beforeEach(function (): void {
    // Monday 2026-11-02 16:30 UTC is Tuesday 00:30 in Manila.
    $this->clock = new FrozenClock(new DateTimeImmutable('2026-11-02T16:30:00Z'));
    $this->app->instance(Clock::class, $this->clock);
    $this->admin = $this->signInAs(['ADMIN']);
    $cashier = $this->makeUser(['CASHIER'], ['display_name' => 'Cash One']);
    $this->supervisor = $this->makeUser(['TEST_SUPERVISOR']);
    $world = $this->sellingProfile();
    $this->terminal = $this->posTerminal([$cashier, $this->supervisor], $world['profile']['id'], ['code' => 'T01']);
    $this->atTerminal($cashier, $this->terminal['id']);
    $this->shift = $this->openShift(0)->json('data.id');
    $burger = ['product_id' => $world['burger']['id'], 'qty' => 1];
    $fries = ['product_id' => $world['fries']['id'], 'qty' => 1];
    // A: Burger with the statutory discount (₱80) + Fries with 30 % (₱35) = ₱115, cash ₱200.
    $this->kept = $this->sell($world['profile']['id'], [['discount_code' => 'T_SCPWD', 'reference' => 'OSCA-0012345'] + $burger, ['discount_code' => 'T_SENIOR'] + $fries],
        [['method' => 'CASH', 'amount_centavos' => 20_000]], 11_500)->assertCreated()->json('data.sale_id');
    // B: a plain Burger by e-wallet, voided.
    $this->voided = $this->sell($world['profile']['id'], [$burger], [['method' => 'EWALLET_EXTERNAL', 'amount_centavos' => 11_200, 'provider' => 'Maya', 'reference_no' => 'MY-1']], 11_200)
        ->assertCreated()->json('data.sale_id');
    $auth = $this->authorize($this->supervisor, 'void', ['sale_id' => $this->voided])->json('data.id');
    $this->postJson("/api/v1/pos/sales/{$this->voided}/void", ['reason' => 'Wrong order', 'authorization_id' => $auth], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    // Two days later: refund the fries.
    $this->clock->advance('+2 days');
    $this->atTerminal($cashier, $this->terminal['id']); // the old session timed out
    $auth = $this->authorize($this->supervisor, 'refund', ['sale_id' => $this->kept])->json('data.id');
    $this->refundId = $this->postJson("/api/v1/pos/sales/{$this->kept}/refunds", ['lines' => [['line_no' => 2, 'qty' => 1]], 'method' => 'CASH', 'reason' => 'Cold', 'authorization_id' => $auth],
        ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');
    $this->reader = app(SalesReader::class);
    $this->all = fn (array $extra = []) => new SalesQuery(...['fromUtc' => '2026-11-01T00:00:00Z', 'toUtc' => '2026-11-10T00:00:00Z', ...$extra]);
});

it('totals kept sales, voids and refunds for reconciliation', function (): void {
    expect($this->reader->totals('2026-11-01T00:00:00Z', '2026-11-03T00:00:00Z'))->toBe([
        'sale_count' => 1, 'gross_centavos' => 16_200, 'discount_centavos' => 4_700, 'net_centavos' => 11_500, 'void_count' => 1,
        'refund_count' => 0, 'refund_centavos' => 0,
    ])->and($this->reader->totals('2026-11-04T00:00:00Z', '2026-11-05T00:00:00Z'))->toMatchArray(['sale_count' => 0, 'refund_count' => 1, 'refund_centavos' => 3_500]);
});

it('lists transactions with filters, terminal scope and totals over the whole set', function (): void {
    $page = $this->reader->transactions(($this->all)(['pageSize' => 1]));
    expect($page->total)->toBe(2)->and($page->rows)->toHaveCount(1)
        ->and($page->totals)->toBe(['count' => 2, 'qty' => 3, 'gross_centavos' => 27_400, 'discount_centavos' => 4_700, 'net_centavos' => 22_700])
        ->and($this->reader->transactions(($this->all)(['productContains' => 'fri']))->rows[0])->toMatchArray(['id' => $this->kept, 'payment_methods' => ['CASH'], 'status' => 'partially_refunded'])
        ->and($this->reader->transactions(($this->all)(['productContains' => 'urg']))->total)->toBe(2)
        ->and($this->reader->transactions(($this->all)(['discountCode' => 'T_SENIOR']))->total)->toBe(1)
        ->and($this->reader->transactions(($this->all)(['status' => 'voided']))->rows[0]['id'])->toBe($this->voided)
        ->and($this->reader->transactions(($this->all)(['terminalUlids' => []]))->total)->toBe(0)
        ->and($this->reader->transactions(($this->all)(['terminalUlids' => ['01KB0ZZZZZZZZZZZZZZZZZZZZZ']]))->total)->toBe(0)
        ->and($this->reader->transactions(($this->all)(['terminalUlids' => [$this->terminal['id']]]))->total)->toBe(2);
});

it('lists voids and refunds with the authorizing supervisor', function (): void {
    $page = $this->reader->voidsAndRefunds(($this->all)());
    expect($page->totals)->toBe(['void_count' => 1, 'void_centavos' => 11_200, 'refund_count' => 1, 'refund_centavos' => 3_500])
        ->and(array_column($page->rows, 'kind'))->toBe(['refund', 'void'])
        ->and($page->rows[1])->toMatchArray(['sale_id' => $this->voided, 'reason' => 'Wrong order', 'authorized_by' => $this->supervisor->ulid])
        ->and($this->reader->refund($this->refundId))->toMatchArray(['sale_id' => $this->kept, 'amount_centavos' => 3_500, 'lines' => [['line_no' => 2, 'qty' => 1, 'amount_centavos' => 3_500]]])
        ->and($this->reader->refund('01KB0ZZZZZZZZZZZZZZZZZZZZZ'))->toBeNull();
});

it('lists payments of kept sales and masks discount references unless revealed', function (): void {
    expect($this->reader->paymentReferences(($this->all)())->totals)->toBe(['count' => 1, 'amount_centavos' => 20_000]);
    $masked = $this->reader->discountLines(($this->all)(), false);
    expect($masked->totals)->toBe(['line_count' => 2, 'discount_centavos' => 4_700, 'vat_exempt_centavos' => 8_000])
        ->and(array_column($masked->rows, 'reference'))->toContain('•••-•••-345')
        ->and(json_encode($masked->rows))->not->toContain('0012345')
        ->and(array_column($this->reader->discountLines(($this->all)(['discountCode' => 'T_SCPWD']), true)->rows, 'reference'))->toBe(['OSCA-0012345']);
});

it('groups sales by Manila weekday and hour, and lists open shifts and readings', function (): void {
    expect($this->reader->hourly('2026-11-01T00:00:00Z', '2026-11-10T00:00:00Z', null, 'Asia/Manila'))->toBe([['weekday' => 2, 'hour' => 0, 'sale_count' => 1, 'net_centavos' => 11_500]])
        ->and($this->reader->hourly('2026-11-01T00:00:00Z', '2026-11-10T00:00:00Z', [], 'Asia/Manila'))->toBe([])
        ->and(array_map(fn ($s) => $s->id, $this->reader->openShifts(null)))->toBe([$this->shift])
        ->and($this->reader->openShifts([]))->toBe([]);
    $this->closeShift($this->shift, [10_000 => 1, 1_000 => 1, 100 => 1, 500 => 3])->assertOk();
    $readings = $this->reader->readings(($this->all)());
    expect($readings->total)->toBe(1)->and($readings->rows[0])->toMatchArray(['type' => 'Z', 'shift_id' => $this->shift, 'sale_count' => 1, 'net_centavos' => 11_500]);
});
