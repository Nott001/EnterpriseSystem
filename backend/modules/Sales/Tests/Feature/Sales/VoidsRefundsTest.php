<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Sales\Tests\Feature\Support\PosWorld;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class, PosWorld::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-05T02:00:00Z'));
    $this->app->instance(Clock::class, $this->clock);
    $this->admin = $this->signInAs(['ADMIN']);
    $this->cashier = $this->makeUser(['CASHIER'], ['display_name' => 'Cash One']);
    $this->supervisor = $this->makeUser(['SUPERVISOR'], ['display_name' => 'Sup One', 'username' => 'sup.one']);
    $this->stranger = $this->makeUser(['SUPERVISOR'], ['display_name' => 'Sup Away']);
    $this->world = $this->sellingProfile();
    $this->pid = $this->world['profile']['id'];
    $this->t01 = $this->posTerminal([$this->cashier, $this->supervisor], $this->pid, ['code' => 'T01']);
    $this->t02 = $this->posTerminal([$this->cashier, $this->stranger], $this->pid, ['code' => 'T02']);
    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->shift = $this->openShift(100_000)->json('data.id');
    // Burger ₱112 ×1 + Fries ₱50 ×3 = ₱262, paid ₱300 cash.
    $this->sale = $this->sell($this->pid, [['product_id' => $this->world['burger']['id'], 'qty' => 1], ['product_id' => $this->world['fries']['id'], 'qty' => 3]],
        [['method' => 'CASH', 'amount_centavos' => 30_000]], 26_200)->assertCreated()->json('data.sale_id');
});

function voidSale(object $test, string $sale, ?string $auth, string $reason = 'Customer changed mind'): TestResponse
{
    return $test->postJson("/api/v1/pos/sales/{$sale}/void", ['reason' => $reason, 'authorization_id' => $auth], ['Idempotency-Key' => (string) Str::uuid()]);
}

function refundSale(object $test, string $sale, array $body): TestResponse
{
    return $test->postJson("/api/v1/pos/sales/{$sale}/refunds", $body + ['method' => 'CASH', 'reason' => 'Cold fries'], ['Idempotency-Key' => (string) Str::uuid()]);
}

it('voids a sale of the open shift with a single-use authorization and returns the cash out of the ledger', function (): void {
    voidSale($this, $this->sale, null)->assertForbidden()->assertJsonPath('code', 'AUTHORIZATION_INVALID');
    $refundAuth = $this->authorize($this->supervisor, 'refund', ['sale_id' => $this->sale])->json('data.id');
    voidSale($this, $this->sale, $refundAuth)->assertForbidden(); // bound to another action

    $auth = $this->authorize($this->supervisor, 'void', ['sale_id' => $this->sale])->assertCreated()->json('data.id');
    voidSale($this, $this->sale, $auth, 'card 4111111111111111')->assertStatus(422)->assertJsonPath('code', 'PAN_DETECTED');
    voidSale($this, $this->sale, $auth)->assertOk()->assertJsonPath('data.status', 'voided');
    voidSale($this, $this->sale, $auth)->assertStatus(409)->assertJsonPath('code', 'SALE_NOT_VOIDABLE');

    $this->getJson('/api/v1/pos/shifts/current')->assertJsonPath('data.cash.expected_centavos', 100_000)->assertJsonPath('data.cash.void_out', 26_200);
    $this->postJson("/api/v1/pos/shifts/{$this->shift}/x-reading")->assertJsonPath('data.data.voids.count', 1)
        ->assertJsonPath('data.data.voids.amount_centavos', 26_200)->assertJsonPath('data.data.sales.count', 0);
    expect(DB::table('pos_sales')->where('ulid', $this->sale)->value('void_authorized_by'))->toBe($this->supervisor->ulid)
        ->and(DB::table('aud_logs')->where('action', 'pos.sale.voided')->value('reason'))->toBe('Customer changed mind');
});

it('refuses voids after the shift closed, and authorizations by unassigned supervisors or the cashier', function (): void {
    $this->authorize($this->stranger, 'void', ['sale_id' => $this->sale])->assertForbidden()->assertJsonPath('code', 'AUTHORIZATION_INVALID');
    $this->authorize($this->cashier, 'void', ['sale_id' => $this->sale])->assertForbidden();

    $this->atTerminal($this->supervisor, $this->t01['id']);
    $this->closeShift($this->shift, [100_000 => 1, 20_000 => 1, 5_000 => 1, 1_000 => 1, 100 => 2], ['note' => 'Cashier went home'])->assertOk();
    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->openShift();
    $auth = $this->authorize($this->supervisor, 'void', ['sale_id' => $this->sale])->json('data.id');
    voidSale($this, $this->sale, $auth)->assertStatus(422)->assertJsonPath('code', 'VOID_NOT_SAME_SHIFT');
});

it('refunds part of a sale by quantity so the line refunds add up to its net (§3.6, POS-11)', function (): void {
    $auth = fn () => $this->authorize($this->supervisor, 'refund', ['sale_id' => $this->sale])->json('data.id');

    refundSale($this, $this->sale, ['lines' => [['line_no' => 2, 'qty' => 1]], 'authorization_id' => $auth()])->assertCreated()
        ->assertJsonPath('data.amount_centavos', 5_000)->assertJsonPath('data.sale_status', 'partially_refunded');
    refundSale($this, $this->sale, ['lines' => [['line_no' => 2, 'qty' => 3]], 'authorization_id' => $auth()])->assertStatus(422)
        ->assertJsonPath('code', 'REFUND_EXCEEDS_REMAINING')->assertJsonValidationErrors('lines.0.qty');
    refundSale($this, $this->sale, ['lines' => [['line_no' => 9, 'qty' => 1]], 'authorization_id' => $auth()])->assertStatus(422)->assertJsonValidationErrors('lines.0.line_no');
    refundSale($this, $this->sale, ['lines' => [['line_no' => 1, 'qty' => 1], ['line_no' => 2, 'qty' => 2]], 'authorization_id' => $auth()])->assertCreated()
        ->assertJsonPath('data.amount_centavos', 21_200)->assertJsonPath('data.sale_status', 'refunded');
    refundSale($this, $this->sale, ['lines' => [['line_no' => 1, 'qty' => 1]], 'authorization_id' => $auth()])->assertStatus(409)->assertJsonPath('code', 'SALE_NOT_REFUNDABLE');

    expect((int) DB::table('pos_refunds')->sum('amount_centavos'))->toBe(26_200);
    $this->getJson('/api/v1/pos/shifts/current')->assertJsonPath('data.cash.refund_out', 26_200)->assertJsonPath('data.cash.expected_centavos', 100_000);
    $this->getJson("/api/v1/pos/sales/{$this->sale}")->assertJsonPath('data.lines.1.refunded_qty', 3)->assertJsonPath('data.status', 'refunded');
    expect(DB::table('aud_logs')->where('action', 'pos.sale.refunded')->count())->toBe(2);
});

it('refunds within the window, at the sale\'s terminal, in cash or a method the customer used', function (): void {
    $auth = fn () => $this->authorize($this->supervisor, 'refund', ['sale_id' => $this->sale])->json('data.id');
    $line = ['lines' => [['line_no' => 1, 'qty' => 1]]];

    refundSale($this, $this->sale, $line + ['method' => 'CARD_EXTERNAL', 'reference_no' => 'R1', 'authorization_id' => $auth()])->assertStatus(422)->assertJsonValidationErrors('method');
    refundSale($this, $this->sale, $line + ['reference_no' => 'R1', 'authorization_id' => $auth()])->assertStatus(422)->assertJsonValidationErrors('reference_no');

    $this->atTerminal($this->stranger, $this->t02['id']);
    refundSale($this, $this->sale, $line + ['authorization_id' => '01KB0ZZZZZZZZZZZZZZZZZZZZZ'])->assertNotFound()->assertJsonPath('code', 'SALE_NOT_FOUND');
    $this->atTerminal($this->cashier, $this->t01['id']);

    // Move the sale back in time rather than the clock (the session would expire).
    $backdate = fn (string $modifier) => DB::table('pos_sales')->where('ulid', $this->sale)->update(['completed_at' => $this->clock->now()->modify($modifier)->format('Y-m-d H:i:s.u')]);
    $backdate('-7 days -1 second');
    refundSale($this, $this->sale, $line + ['authorization_id' => $auth()])->assertStatus(422)->assertJsonPath('code', 'REFUND_WINDOW_EXPIRED');
    $backdate('-7 days');
    refundSale($this, $this->sale, $line + ['authorization_id' => $auth()])->assertCreated();
});

it('needs an open shift on the terminal for any refund, and refunds non-cash with a reference outside the drawer', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $card = $this->sell($this->pid, [['product_id' => $this->world['burger']['id'], 'qty' => 1]],
        [['method' => 'CARD_EXTERNAL', 'amount_centavos' => 11_200, 'reference_no' => 'APP9', 'card_brand' => 'JCB']], 11_200)->json('data.sale_id');
    $auth = $this->authorize($this->supervisor, 'refund', ['sale_id' => $card])->json('data.id');
    refundSale($this, $card, ['lines' => [['line_no' => 1, 'qty' => 1]], 'method' => 'CARD_EXTERNAL', 'reference_no' => 'RF-77', 'authorization_id' => $auth])
        ->assertCreated()->assertJsonPath('data.reference_no', 'RF-77');
    $this->getJson('/api/v1/pos/shifts/current')->assertJsonPath('data.cash.refund_out', 0);

    $this->closeShift($this->shift, [10_000 => 13, 5_000 => 1, 1_000 => 1, 100 => 2])->assertOk(); // ₱1,262 counted, no variance
    $auth = $this->authorize($this->supervisor, 'refund', ['sale_id' => $this->sale])->json('data.id');
    refundSale($this, $this->sale, ['lines' => [['line_no' => 1, 'qty' => 1]], 'authorization_id' => $auth])->assertStatus(409)->assertJsonPath('code', 'NO_OPEN_SHIFT');
});

it('locks a supervisor after 5 failed authorizations, like a failed login (AUTH-04, ADR 030 item 4)', function (): void {
    foreach (range(1, 5) as $n) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$n}"]);
        $this->authorize($this->supervisor, 'void', ['sale_id' => $this->sale], 'wrong password')->assertForbidden();
    }
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9']);
    $this->authorize($this->supervisor, 'void', ['sale_id' => $this->sale], 'still wrong')->assertForbidden()->assertJsonPath('code', 'AUTHORIZATION_INVALID');
    $this->authorize($this->supervisor, 'void', ['sale_id' => $this->sale])->assertStatus(423)->assertJsonPath('code', 'AUTH_LOCKED');
    expect(DB::table('aud_logs')->where('action', 'auth.supervisor_check')->where('outcome', 'failed')->count())->toBe(5)
        ->and(DB::table('aud_logs')->where('action', 'auth.supervisor_check')->where('outcome', 'denied')->count())->toBe(2);
});
