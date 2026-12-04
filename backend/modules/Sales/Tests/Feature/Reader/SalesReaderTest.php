<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\Sales\Contracts\Events\RefundIssued;
use Modules\Sales\Contracts\Events\SaleCompleted;
use Modules\Sales\Contracts\Events\SaleVoided;
use Modules\Sales\Contracts\Events\ShiftClosed;
use Modules\Sales\Contracts\Events\ShiftOpened;
use Modules\Sales\Contracts\SalesReader;
use Modules\Sales\Tests\Feature\Support\PosWorld;
use Tests\Support\SignsIn;

uses(SignsIn::class, PosWorld::class);

// Spec 09 §10: Reporting (spec 11) reads sales through SalesReader and projects the five events.

it('publishes the POS events and serves sales, refunds and shifts to other modules', function (): void {
    // Faked first: the event bus keeps the dispatcher it was built with.
    Event::fake([ShiftOpened::class, SaleCompleted::class, SaleVoided::class, RefundIssued::class, ShiftClosed::class]);
    $this->admin = $this->signInAs(['ADMIN']);
    $cashier = $this->makeUser(['CASHIER'], ['display_name' => 'Cash One']);
    $supervisor = $this->makeUser(['TEST_SUPERVISOR']);
    $world = $this->sellingProfile();
    $terminal = $this->posTerminal([$cashier, $supervisor], $world['profile']['id'], ['code' => 'T01']);
    $from = gmdate('Y-m-d\TH:i:s\Z', time() - 60);

    $this->atTerminal($cashier, $terminal['id']);
    $shift = $this->openShift(0)->json('data.id');
    $burger = ['product_id' => $world['burger']['id'], 'qty' => 2];
    $kept = $this->sell($world['profile']['id'], [$burger], [['method' => 'CASH', 'amount_centavos' => 22_400]], 22_400)->json('data.sale_id');
    $voided = $this->sell($world['profile']['id'], [$burger], [['method' => 'EWALLET_EXTERNAL', 'amount_centavos' => 22_400, 'provider' => 'Maya', 'reference_no' => 'MY-1']], 22_400)->json('data.sale_id');
    $auth = $this->authorize($supervisor, 'void', ['sale_id' => $voided])->json('data.id');
    $this->postJson("/api/v1/pos/sales/{$voided}/void", ['reason' => 'Wrong order', 'authorization_id' => $auth], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    $auth = $this->authorize($supervisor, 'refund', ['sale_id' => $kept])->json('data.id');
    $this->postJson("/api/v1/pos/sales/{$kept}/refunds", ['lines' => [['line_no' => 1, 'qty' => 1]], 'method' => 'CASH', 'reason' => 'Burnt', 'authorization_id' => $auth], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $this->closeShift($shift, [10_000 => 1, 1_000 => 1, 100 => 2])->assertOk();

    Event::assertDispatched(ShiftOpened::class, fn (ShiftOpened $e) => $e->shiftUlid === $shift && $e->openingFloatCentavos === 0);
    Event::assertDispatchedTimes(SaleCompleted::class, 2);
    Event::assertDispatched(SaleVoided::class, fn (SaleVoided $e) => $e->saleUlid === $voided && $e->authorizedBy === $supervisor->ulid);
    Event::assertDispatched(RefundIssued::class, fn (RefundIssued $e) => $e->saleUlid === $kept && $e->amountCentavos === 11_200 && $e->method === 'CASH');
    Event::assertDispatched(ShiftClosed::class, fn (ShiftClosed $e) => $e->expectedCashCentavos === 11_200 && $e->varianceCentavos === 0);

    $reader = app(SalesReader::class);
    $to = gmdate('Y-m-d\TH:i:s\Z', time() + 60);
    $sales = $reader->sales($from, $to);
    expect(array_map(fn ($s) => $s->status, $sales))->toBe(['partially_refunded', 'voided'])
        ->and($sales[0]->lines[0])->toMatchArray(['sku' => 'BURGER', 'qty' => 2, 'refunded_qty' => 1, 'line_net_centavos' => 22_400])
        ->and($sales[1]->payments[0])->toBe(['method' => 'EWALLET_EXTERNAL', 'amount_centavos' => 22_400, 'provider' => 'Maya', 'card_brand' => null])
        ->and($sales[0]->shiftUlid)->toBe($shift)
        ->and($reader->sales($from, $to, after: $sales[0]->id))->toHaveCount(1)
        ->and($reader->sale($kept)?->receiptNo)->toBe('T01-00000001')
        ->and($reader->refunds($from, $to)[0])->toMatchArray(['sale_id' => $kept, 'amount_centavos' => 11_200, 'lines' => [['line_no' => 1, 'qty' => 1, 'amount_centavos' => 11_200]]]);
    $view = $reader->shift($shift);
    expect($view?->status)->toBe('closed')->and(array_column($view->readings, 'type'))->toBe(['Z'])
        ->and($reader->shifts($from, $to))->toHaveCount(1)->and($reader->sale('01KB0ZZZZZZZZZZZZZZZZZZZZZ'))->toBeNull()
        ->and(json_encode($sales))->not->toContain('reference_enc');
});
