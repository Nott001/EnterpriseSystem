<?php

declare(strict_types=1);

namespace Modules\Reporting\Tests\Feature\Support;

use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Sales\Tests\Feature\Support\PosWorld;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;

/**
 * A small scripted sales world for report tests, built through the real POS endpoints: two terminals, a cashier
 * on each, and sales across Manila days with a void and a later refund. Use with SignsIn.
 */
trait SalesScenario
{
    use PosWorld;

    protected FrozenClock $clock;

    /** @var array<string, mixed> */
    protected array $world;

    /** @var array<string, mixed> */
    protected array $t1;

    /** @var array<string, mixed> */
    protected array $t2;

    protected UserRecord $cashier1;

    protected UserRecord $cashier2;

    protected UserRecord $supervisor;

    /** Tuesday 3 Nov 2026, 00:30 in Manila. */
    protected function startScenario(string $at = '2026-11-02T16:30:00Z'): void
    {
        $this->clock = new FrozenClock(new \DateTimeImmutable($at));
        $this->app->instance(Clock::class, $this->clock);
        $this->signInAs(['ADMIN']);
        $this->cashier1 = $this->makeUser(['CASHIER'], ['display_name' => 'Cash One', 'username' => 'cash.one']);
        $this->cashier2 = $this->makeUser(['CASHIER'], ['display_name' => 'Cash Two', 'username' => 'cash.two']);
        $this->supervisor = $this->makeUser(['TEST_SUPERVISOR'], ['display_name' => 'Sup One', 'username' => 'sup.one']);
        $this->world = $this->sellingProfile();
        $this->t1 = $this->posTerminal([$this->cashier1, $this->supervisor], $this->world['profile']['id'], ['code' => 'T01']);
        $this->t2 = $this->posTerminal([$this->cashier2], $this->world['profile']['id'], ['code' => 'T02']);
    }

    /**
     * Day 1 (3 Nov): T01 sells a discounted burger and fries (₱115) and a burger that is voided, then takes an X
     * reading; T02 sells two fries.
     * Day 3 (5 Nov): the fries of the first sale are refunded on T01.
     *
     * @return array{kept: string, voided: string, t2sale: string, refund: string}
     */
    protected function scriptedSales(): array
    {
        $burger = ['product_id' => $this->world['burger']['id'], 'qty' => 1];
        $fries = ['product_id' => $this->world['fries']['id'], 'qty' => 1];
        $pid = $this->world['profile']['id'];

        $this->atTerminal($this->cashier1, $this->t1['id']);
        $shift = $this->openShift(0)->assertCreated()->json('data.id');
        $kept = $this->sell($pid, [['discount_code' => 'T_SCPWD', 'reference' => 'OSCA-0012345'] + $burger, ['discount_code' => 'T_SENIOR'] + $fries],
            [['method' => 'CASH', 'amount_centavos' => 20_000]], 11_500)->assertCreated()->json('data.sale_id');
        $voided = $this->sell($pid, [$burger], [['method' => 'EWALLET_EXTERNAL', 'amount_centavos' => 11_200, 'provider' => 'Maya', 'reference_no' => 'MY-1']], 11_200)
            ->assertCreated()->json('data.sale_id');
        $auth = $this->authorize($this->supervisor, 'void', ['sale_id' => $voided])->json('data.id');
        $this->postJson("/api/v1/pos/sales/{$voided}/void", ['reason' => 'Wrong order', 'authorization_id' => $auth], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->postJson("/api/v1/pos/shifts/{$shift}/x-reading")->assertSuccessful();

        $this->atTerminal($this->cashier2, $this->t2['id']);
        $this->openShift(0)->assertCreated();
        $t2sale = $this->sell($pid, [['product_id' => $this->world['fries']['id'], 'qty' => 2]], [['method' => 'CARD_EXTERNAL', 'amount_centavos' => 10_000, 'reference_no' => 'AP-77', 'card_brand' => 'Visa', 'card_last4' => '4242']], 10_000)
            ->assertCreated()->json('data.sale_id');

        $this->clock->advance('+2 days');
        $this->atTerminal($this->cashier1, $this->t1['id']);
        $auth = $this->authorize($this->supervisor, 'refund', ['sale_id' => $kept])->json('data.id');
        $refund = $this->postJson("/api/v1/pos/sales/{$kept}/refunds", ['lines' => [['line_no' => 2, 'qty' => 1]], 'method' => 'CASH', 'reason' => 'Cold', 'authorization_id' => $auth],
            ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');

        return ['kept' => $kept, 'voided' => $voided, 't2sale' => $t2sale, 'refund' => $refund];
    }
}
