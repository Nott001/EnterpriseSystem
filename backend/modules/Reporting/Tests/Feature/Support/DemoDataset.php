<?php

declare(strict_types=1);

namespace Modules\Reporting\Tests\Feature\Support;

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Modules\Sales\Tests\Feature\Support\PosWorld;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;

/**
 * The spec 11 §7 dataset (ADR 035 item 20), built through the real POS and Payroll endpoints so every projection
 * is fed by its listeners: 90 days from 1 September 2026, 3 terminals, 2 profiles, 1,500 sales with about 3 %
 * voided and 4 % refunded, and 6 released semi-monthly runs for 30 employees. Deterministic for a seed. Use with
 * SignsIn.
 */
trait DemoDataset
{
    use PayrollApi;
    use PosWorld;

    protected FrozenClock $demoClock;

    /** @var list<array{id: string, profile: string}> */
    protected array $demoTerminals = [];

    /** @var list<string> */
    protected array $demoRuns = [];

    protected function buildDemoDataset(int $seed = 11, int $days = 90, int $sales = 1_500): void
    {
        mt_srand($seed);
        // The limiters count real seconds, not the frozen clock; a bulk build would trip them. Their own tests cover them.
        $this->withoutMiddleware([ThrottleRequests::class, ThrottleRequestsWithRedis::class]);
        $this->demoClock = new FrozenClock(new \DateTimeImmutable('2026-08-31T23:00:00Z')); // 1 Sep, 07:00 in Manila
        $this->app->instance(Clock::class, $this->demoClock);
        $admin = $this->signInAs(['ADMIN']);
        $supervisor = $this->makeUser(['SUPERVISOR'], ['username' => 'demo.supervisor', 'display_name' => 'Demo Supervisor']);

        $food = $this->sellingProfile();
        $drinks = $this->profile(['name' => 'Drinks', 'tax_mode' => 'vat_inclusive', 'vat_ppm' => 120_000, 'payment_methods' => ['CASH', 'EWALLET_EXTERNAL']]);
        $page = $this->page($drinks['id'], ['name' => 'Cold']);
        $tea = $this->product(['sku' => 'TEA', 'name' => 'Iced tea', 'base_price_centavos' => 4_500]);
        $shake = $this->product(['sku' => 'SHAKE', 'name' => 'Mango shake', 'base_price_centavos' => 9_900]);
        $this->placeItems($page, [['product_id' => $tea['id']], ['product_id' => $shake['id']]])->assertOk();
        $this->publish($drinks['id'])->assertCreated();
        $menus = [$food['profile']['id'] => [$food['burger']['id'], $food['fries']['id']], $drinks['id'] => [$tea['id'], $shake['id']]];

        $cashiers = [];
        foreach ([0, 1, 2] as $i) {
            $cashiers[$i] = $this->makeUser(['CASHIER'], ['username' => "demo.cashier{$i}", 'display_name' => 'Demo Cashier '.($i + 1)]);
            $profile = $i === 2 ? $drinks['id'] : $food['profile']['id'];
            $terminal = $this->posTerminal([$cashiers[$i], $supervisor], $profile, ['code' => sprintf('D%02d', $i + 1)]);
            $this->demoTerminals[$i] = ['id' => $terminal['id'], 'profile' => $profile];
        }

        $perDay = intdiv($sales, $days);
        $extra = $sales - $perDay * $days;
        $sold = [];
        $start = $this->demoClock->now();
        for ($day = 0; $day < $days; $day++) {
            // Each business day starts at 07:00 in Manila.
            $this->demoClock->advance(($start->modify("+{$day} days")->getTimestamp() - $this->demoClock->now()->getTimestamp()).' seconds');
            $todays = $perDay + ($day < $extra ? 1 : 0);
            foreach ([0, 1, 2] as $t) {
                $this->atTerminal($cashiers[$t], $this->demoTerminals[$t]['id']);
                if ($day === 0) {
                    $this->openShift(0)->assertCreated();
                }
                for ($i = $t; $i < $todays; $i += 3) {
                    $this->demoClock->advance('+'.mt_rand(3, 12).' minutes'); // inside the 15-minute idle timeout
                    $profile = $this->demoTerminals[$t]['profile'];
                    $sold[] = [$t, $this->demoSale($profile, $menus[$profile], $profile === $food['profile']['id']), $day];
                }
                $last = end($sold);
                // About 3 % voided, at once (Spec 09 allows a void only within the sale's shift).
                if ($last !== false && mt_rand(1, 100) <= 9) {
                    $this->demoVoid($supervisor, $last[1]);
                }
            }
            // About 4 % refunded one to six days later (Spec 09 allows refunds for 7 days).
            if ($day > 0) {
                foreach ([0, 1, 2] as $t) {
                    if (mt_rand(1, 100) <= 22) {
                        $candidates = array_values(array_filter($sold, fn ($s) => $s[0] === $t && $s[2] < $day && $s[2] >= $day - 6));
                        $pick = $candidates[mt_rand(0, count($candidates) - 1)];
                        $this->atTerminal($cashiers[$t], $this->demoTerminals[$t]['id']);
                        $this->demoRefund($supervisor, $pick[1]);
                    }
                }
            }
        }

        $this->flushSession();
        $officer = $this->signInAs(['PAYROLL_OFFICER']);
        for ($i = 0; $i < 30; $i++) {
            $this->employee(['date_hired' => '2025-06-02']);
        }
        $approver = $this->makeUser(['PAYROLL_APPROVER']);
        foreach (['2026-08-A', '2026-08-B', '2026-09-A', '2026-09-B', '2026-10-A', '2026-10-B'] as $code) {
            $this->flushSession();
            $this->signInExisting($officer);
            $run = $this->createRun($code)->assertCreated()->json('data');
            $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk();
            $this->postJson("/api/v1/payroll/runs/{$run['id']}/submit")->assertOk();
            $this->approveAndRelease($run['id'], $approver);
            $this->demoRuns[] = $run['id'];
        }
        $this->flushSession();
        $this->signInExisting($admin);
    }

    /** @param list<string> $menu product IDs */
    private function demoSale(string $profile, array $menu, bool $withDiscount): ?string
    {
        $lines = [];
        foreach ($menu as $product) {
            if (mt_rand(0, 1) === 1 || $lines === []) {
                $lines[] = ['product_id' => $product, 'qty' => mt_rand(1, 3)];
            }
        }
        // About 10 % of food sales carry the senior discount on their first line. The quote prices the cart with the
        // real pricer, so discounts and VAT match what the till would charge.
        if ($withDiscount && mt_rand(1, 100) <= 10) {
            $lines[0]['discount_code'] = 'T_SENIOR';
        }
        $due = (int) $this->postJson('/api/v1/pos/quotes', ['profile_id' => $profile, 'lines' => $lines])->assertOk()->json('data.amount_due_centavos');
        $payment = mt_rand(1, 100) <= 70
            ? ['method' => 'CASH', 'amount_centavos' => (int) (ceil($due / 10_000) * 10_000)]
            : ['method' => 'EWALLET_EXTERNAL', 'amount_centavos' => $due, 'provider' => 'GCash', 'reference_no' => 'GC-'.mt_rand(100_000, 999_999)];

        return $this->sell($profile, $lines, [$payment], $due)->assertCreated()->json('data.sale_id');
    }

    private function demoVoid(UserRecord $supervisor, ?string $sale): void
    {
        $auth = $this->authorize($supervisor, 'void', ['sale_id' => $sale])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/pos/sales/{$sale}/void", ['reason' => 'Customer cancelled', 'authorization_id' => $auth], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    }

    private function demoRefund(UserRecord $supervisor, ?string $sale): void
    {
        $view = $this->getJson("/api/v1/pos/sales/{$sale}")->assertOk()->json('data');
        if ($view['status'] !== 'completed') {
            return;
        }
        $auth = $this->authorize($supervisor, 'refund', ['sale_id' => $sale])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/pos/sales/{$sale}/refunds", ['lines' => [['line_no' => 1, 'qty' => 1]], 'method' => 'CASH', 'reason' => 'Returned', 'authorization_id' => $auth],
            ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    }
}
