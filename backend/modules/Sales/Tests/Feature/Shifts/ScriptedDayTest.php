<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Sales\Tests\Feature\Support\PosWorld;
use Tests\Support\SignsIn;

uses(SignsIn::class, PosWorld::class);

/*
| Spec 09 acceptance: shift close computes expected cash, counted cash and variance for a scripted day
| (opening ₱2,000.00; 3 cash sales; 1 split tender; 1 cash refund; paid-out ₱150.00), and the Z-reading
| matches the sum of the sales.
*/
it('closes a scripted day with the right expected cash, variance and Z-reading', function (): void {
    $this->signInAs(['ADMIN']);
    $cashier = $this->makeUser(['CASHIER'], ['display_name' => 'Cash One']);
    $supervisor = $this->makeUser(['TEST_SUPERVISOR'], ['display_name' => 'Sup One']);
    $world = $this->sellingProfile();
    $pid = $world['profile']['id'];
    $terminal = $this->posTerminal([$cashier, $supervisor], $pid, ['code' => 'T01']);
    $burger = fn (int $qty) => ['product_id' => $world['burger']['id'], 'qty' => $qty];
    $fries = fn (int $qty) => ['product_id' => $world['fries']['id'], 'qty' => $qty];
    $cash = fn (int $amount) => ['method' => 'CASH', 'amount_centavos' => $amount];

    $this->atTerminal($cashier, $terminal['id']);
    $shift = $this->openShift(200_000)->assertCreated()->json('data.id');

    // Three cash sales: ₱112.00 (paid ₱200.00), ₱100.00 (exact), ₱162.00 (paid ₱500.00).
    $this->sell($pid, [$burger(1)], [$cash(20_000)], 11_200)->assertCreated()->assertJsonPath('data.totals.change_centavos', 8_800);
    $friesSale = $this->sell($pid, [$fries(2)], [$cash(10_000)], 10_000)->assertCreated()->json('data.sale_id');
    $this->sell($pid, [$burger(1), $fries(1)], [$cash(50_000)], 16_200)->assertCreated()->assertJsonPath('data.totals.change_centavos', 33_800);
    // One split tender: ₱112.00 as ₱50.00 by card and ₱100.00 cash (change ₱38.00).
    $this->sell($pid, [$burger(1)], [
        ['method' => 'CARD_EXTERNAL', 'amount_centavos' => 5_000, 'reference_no' => 'APPR-1', 'card_brand' => 'Visa', 'card_last4' => '4242'],
        $cash(10_000),
    ], 11_200)->assertCreated()->assertJsonPath('data.totals.change_centavos', 3_800);
    // One cash refund: one of the two fries (₱50.00).
    $auth = $this->authorize($supervisor, 'refund', ['sale_id' => $friesSale])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/pos/sales/{$friesSale}/refunds", [
        'lines' => [['line_no' => 1, 'qty' => 1]], 'method' => 'CASH', 'reason' => 'Cold fries', 'authorization_id' => $auth,
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->assertJsonPath('data.amount_centavos', 5_000);
    // Paid-out ₱150.00.
    $this->postJson("/api/v1/pos/shifts/{$shift}/cash-movements", ['type' => 'paid_out', 'amount_centavos' => 15_000, 'reason' => 'Ice delivery'], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertCreated();

    // ₱2,000.00 + cash kept (112 + 100 + 162 + 62) − refund 50 − paid-out 150 = ₱2,236.00.
    $expected = 200_000 + 11_200 + 10_000 + 16_200 + 6_200 - 5_000 - 15_000;
    expect($expected)->toBe(223_600);
    $this->getJson('/api/v1/pos/shifts/current')->assertJsonPath('data.cash.expected_centavos', $expected);

    // Counted ₱2,235.00: ₱1.00 short.
    $closed = $this->closeShift($shift, [100_000 => 2, 10_000 => 2, 1_000 => 3, 500 => 1])->assertOk();
    $closed->assertJsonPath('data.shift.expected_cash_centavos', 223_600)
        ->assertJsonPath('data.shift.counted_cash_centavos', 223_500)
        ->assertJsonPath('data.shift.variance_centavos', -100);

    $z = $closed->json('data.reading.data');
    $salesSum = (int) DB::table('pos_sales')->join('pos_shifts', 'pos_shifts.id', '=', 'pos_sales.shift_id')
        ->where('pos_shifts.ulid', $shift)->sum('pos_sales.amount_due_centavos');
    expect($closed->json('data.reading.type'))->toBe('Z')
        ->and($z['receipts']['count'])->toBe(4)
        ->and($z['sales']['count'])->toBe(4)
        ->and($z['sales']['net_centavos'])->toBe(48_600)
        ->and($salesSum)->toBe(48_600)
        ->and($z['refunds'])->toBe(['count' => 1, 'amount_centavos' => 5_000])
        ->and($z['cash']['expected_centavos'])->toBe(223_600)
        ->and($z['cash']['paid_out'])->toBe(15_000)
        ->and($z['cash']['refund_out'])->toBe(5_000)
        ->and(collect($z['payments'])->firstWhere('method', 'CARD_EXTERNAL')['amount_centavos'])->toBe(5_000);
});
