<?php

declare(strict_types=1);

namespace Modules\Sales\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Identity\Contracts\DemoActor;
use Modules\Identity\Contracts\SessionTerminal;
use Modules\Identity\Contracts\SupervisorCredentials;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Sales\Application\Authorizations;
use Modules\Sales\Application\ReadingBuilder;
use Modules\Sales\Application\Refunds;
use Modules\Sales\Application\Sales;
use Modules\Sales\Application\Shifts;
use Modules\Sales\Application\Voids;
use Modules\Sales\Domain\Denominations;
use Modules\Sales\Infrastructure\Persistence\SaleRecord;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use RuntimeException;

/**
 * POS trading for the staging demo (ADR 038, 039): a shift a day on each demo terminal for the last $days days, with
 * sales at shop hours, sold as the demo cashiers through the same quote, sale, void, refund and shift services as the
 * till. Customers pay cash, card or e-wallet where the profile takes them, and some lines get a discount. Now and then
 * a sale is voided or partly refunded with the terminal supervisor's authorization, and cash is paid out of the
 * drawer. Prices, VAT, receipt numbers and the cash ledger are the real ones; each shift closes with a count of the
 * expected cash. The clock is set back for each day, so dates and reports look like months of business. Run after
 * CatalogDemoExtrasSeeder. Runs once: it stops if any sale exists.
 */
final class SalesDemoSeeder extends Seeder
{
    /** terminal code => cashiers taking turns by day */
    private const CASHIERS = ['T01' => ['demo.cashier1', 'demo.cashier2'], 'T02' => ['demo.cashier3'], 'T03' => ['demo.cashier4'], 'T04' => ['demo.cashier5']];

    /** terminal code => the supervisor who authorizes voids and refunds there */
    private const SUPERVISORS = ['T01' => 'demo.supervisor', 'T02' => 'demo.supervisor', 'T03' => 'demo.supervisor2', 'T04' => 'demo.supervisor2'];

    private const FLOAT = 200_000; // ₱2,000.00

    private const BRANDS = ['Visa', 'Mastercard', 'JCB', 'AmEx'];

    private const PROVIDERS = ['GCash', 'Maya'];

    public int $days = 60;

    /** Sales per terminal per day: from, to. */
    public int $minSales = 8;

    public int $maxSales = 22;

    /** One in this many shifts has a void, a refund and a paid-out; 0 for none. */
    public int $exceptionsEvery = 4;

    public function run(): void
    {
        if (! app()->environment(DemoActor::ENVIRONMENTS)) {
            throw new RuntimeException('Demo data runs only in local, staging and testing.');
        }
        if (DB::table('pos_sales')->exists()) {
            return;
        }

        mt_srand(13);
        $actor = app(DemoActor::class);
        $session = app(SessionTerminal::class);
        $catalog = app(CatalogReader::class);
        $users = app(UserDirectory::class);
        $realClock = app(Clock::class);
        $realCredentials = app(SupervisorCredentials::class);
        // Each business day opens at 08:00 in Manila (00:00 UTC).
        $firstDay = $realClock->now()->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0)->modify("-{$this->days} days");
        $clock = new FrozenClock($firstDay);
        app()->instance(Clock::class, $clock);
        app()->instance(SupervisorCredentials::class, $actor->supervisorCredentials());

        try {
            // Resolved after the swaps, so they stamp the demo day and accept the demo supervisors.
            $shifts = app(Shifts::class);
            $sales = app(Sales::class);
            $voids = app(Voids::class);
            $refunds = app(Refunds::class);
            $authorizations = app(Authorizations::class);
            $terminals = $this->terminals($catalog, $users);
            $shiftNo = 0;

            for ($day = 0; $day < $this->days; $day++) {
                foreach ($terminals as $code => $terminalUlid) {
                    $cashiers = self::CASHIERS[$code];
                    $this->moveTo($clock, $firstDay->modify("+{$day} days")->modify('+'.mt_rand(0, 20).' minutes'));
                    $actor->actAs($cashiers[$day % count($cashiers)]);
                    $session->bind($terminalUlid);
                    $shift = $shifts->open(self::FLOAT);
                    $menu = $this->menu($catalog, $terminalUlid);
                    $exceptions = $this->exceptionsEvery > 0 && ++$shiftNo % $this->exceptionsEvery === 0;
                    // Weekends are busier.
                    $weekend = in_array((int) $clock->now()->format('N'), [6, 7], true);
                    $count = mt_rand($this->minSales, $this->maxSales) + ($weekend ? intdiv($this->maxSales, 3) : 0);
                    $sold = [];
                    for ($i = 0; $i < $count; $i++) {
                        $clock->advance('+'.mt_rand(6, 25).' minutes');
                        $sold[] = $this->sell($sales, $menu);
                    }
                    if ($exceptions && count($sold) >= 2) {
                        $supervisor = self::SUPERVISORS[$code];
                        $clock->advance('+5 minutes');
                        $void = $sold[count($sold) - 1];
                        $auth = $authorizations->issue($supervisor, '', null, 'void', $void->ulid, null, null);
                        $voids->void($void->ulid, ['Customer changed their mind', 'Rang up the wrong item', 'Duplicate sale'][mt_rand(0, 2)], $auth->ulid);
                        $clock->advance('+10 minutes');
                        $this->refund($refunds, $authorizations, $supervisor, $sold[0]);
                        $clock->advance('+5 minutes');
                        $shifts->recordMovement($shift->ulid, 'paid_out', 15_000 + 5_000 * mt_rand(0, 6), ['Bought ice', 'Cleaning supplies', 'Delivery tip', 'Coins for change'][mt_rand(0, 3)]);
                    }
                    $clock->advance('+15 minutes');
                    $shifts->close($shift->ulid, $this->counts(ReadingBuilder::ledger($shifts->find($shift->ulid))->expected()), null, null);
                }
            }
        } finally {
            app()->instance(Clock::class, $realClock);
            app()->instance(SupervisorCredentials::class, $realCredentials);
            $actor->clear();
        }
    }

    /** @return array<string, string> code => terminal ULID */
    private function terminals(CatalogReader $catalog, UserDirectory $users): array
    {
        $found = [];
        foreach (self::CASHIERS as $code => $cashiers) {
            $ulid = $users->ulidForUsername($cashiers[0]) ?? throw new RuntimeException("Run IdentityDemoSeeder first ({$cashiers[0]}).");
            foreach ($catalog->terminalsForUser($ulid) as $terminal) {
                if ($terminal->code === $code) {
                    $found[$code] = $terminal->id;
                }
            }
        }

        return $found;
    }

    /**
     * What a cashier can ring up on the terminal: every item on every page of each published profile, with the
     * profile's payment methods and the discounts a cashier can give without a reference.
     *
     * @return list<array{profile: string, methods: list<string>, discounts: list<string>, lines: list<array{product_id: string, page_id: string, modifier_option_ids: list<string>, discountable: bool}>}>
     */
    private function menu(CatalogReader $catalog, string $terminalUlid): array
    {
        $menu = [];
        foreach ($catalog->layoutForTerminal($terminalUlid)->profiles ?? [] as $profile) {
            $lines = [];
            foreach ($profile['snapshot']['pages'] ?? [] as $page) {
                foreach ($page['items'] ?? [] as $item) {
                    $options = [];
                    foreach ($item['modifier_groups'] ?? [] as $group) {
                        $wanted = (int) $group['min_select'] > 0 ? 1 : (mt_rand(1, 3) === 1 ? 1 : 0);
                        if ($wanted > 0 && ($group['options'] ?? []) !== []) {
                            $options[] = (string) $group['options'][mt_rand(0, count($group['options']) - 1)]['id'];
                        }
                    }
                    $lines[] = ['product_id' => (string) $item['product_id'], 'page_id' => (string) $page['id'], 'modifier_option_ids' => $options,
                        'discountable' => ($item['type'] ?? 'item') !== 'bundle' && (bool) ($item['discount_eligible'] ?? false)];
                }
            }
            $discounts = [];
            foreach ($profile['snapshot']['discount_types'] ?? [] as $type) {
                if ((bool) $type['active'] && ! (bool) $type['requires_reference'] && (int) $type['rate_ppm'] > 0) {
                    $discounts[] = (string) $type['code'];
                }
            }
            if ($lines !== []) {
                $menu[] = ['profile' => (string) $profile['id'], 'methods' => array_values((array) ($profile['snapshot']['profile']['payment_methods'] ?? ['CASH'])),
                    'discounts' => $discounts, 'lines' => $lines];
            }
        }

        return $menu !== [] ? $menu : throw new RuntimeException("Terminal {$terminalUlid} has nothing published to sell.");
    }

    /** @param list<array{profile: string, methods: list<string>, discounts: list<string>, lines: list<array{product_id: string, page_id: string, modifier_option_ids: list<string>, discountable: bool}>}> $menu */
    private function sell(Sales $sales, array $menu): SaleRecord
    {
        $profile = $menu[mt_rand(0, count($menu) - 1)];
        $lines = [];
        $picked = [];
        $wanted = mt_rand(1, 4);
        for ($i = 0; $i < $wanted; $i++) {
            $line = $profile['lines'][mt_rand(0, count($profile['lines']) - 1)];
            if (isset($picked[$line['product_id']])) {
                continue;
            }
            $picked[$line['product_id']] = true;
            $discountable = $line['discountable'];
            unset($line['discountable']);
            $line += ['qty' => mt_rand(1, 3)];
            if ($discountable && $profile['discounts'] !== [] && mt_rand(1, 100) <= 12) {
                $line['discount_code'] = $profile['discounts'][mt_rand(0, count($profile['discounts']) - 1)];
            }
            $lines[] = $line;
        }
        $due = $sales->quote($profile['profile'], $lines, null)->totals->amountDueCentavos;

        $roll = mt_rand(1, 100);
        if ($roll <= 25 && in_array('CARD_EXTERNAL', $profile['methods'], true)) {
            $payment = ['method' => 'CARD_EXTERNAL', 'amount_centavos' => $due, 'card_brand' => self::BRANDS[mt_rand(0, 3)],
                'card_last4' => sprintf('%04d', mt_rand(0, 9999)), 'reference_no' => sprintf('AP%06d', mt_rand(0, 999_999))];
        } elseif ($roll <= 45 && in_array('EWALLET_EXTERNAL', $profile['methods'], true)) {
            $payment = ['method' => 'EWALLET_EXTERNAL', 'amount_centavos' => $due, 'provider' => self::PROVIDERS[mt_rand(0, 1)],
                'reference_no' => sprintf('EW%010d', mt_rand(0, 2_000_000_000))];
        } else {
            // Most customers hand over a round amount; the till gives change.
            $payment = ['method' => 'CASH', 'amount_centavos' => mt_rand(1, 100) <= 60 ? (int) (ceil($due / 10_000) * 10_000) : $due];
        }

        return $sales->complete($profile['profile'], $lines, [$payment], $due);
    }

    /** A refund of one unit of the sale's first line, back the way the customer paid. */
    private function refund(Refunds $refunds, Authorizations $authorizations, string $supervisor, SaleRecord $sale): void
    {
        $line = DB::table('pos_sale_lines')->where('sale_id', $sale->id)->orderBy('line_no')->first(['line_no']);
        $payment = DB::table('pos_payments')->where('sale_id', $sale->id)->orderBy('id')->first(['method']);
        if ($line === null || $payment === null) {
            return;
        }
        $method = (string) $payment->method;
        $auth = $authorizations->issue($supervisor, '', null, 'refund', $sale->ulid, null, null);
        $refunds->refund($sale->ulid, [['line_no' => (int) $line->line_no, 'qty' => 1]], $method,
            $method === 'CASH' ? null : sprintf('RF%06d', mt_rand(0, 999_999)),
            ['Item was cold', 'Wrong order', 'Damaged item', 'Customer complaint'][mt_rand(0, 3)], $auth->ulid);
    }

    /** @return array<int, int> denomination => count, largest notes first */
    private function counts(int $expected): array
    {
        $counts = [];
        foreach (Denominations::ALL as $denomination) {
            $counts[$denomination] = intdiv($expected, $denomination);
            $expected -= $counts[$denomination] * $denomination;
        }

        return $counts;
    }

    private function moveTo(FrozenClock $clock, \DateTimeImmutable $at): void
    {
        $clock->advance(($at->getTimestamp() - $clock->now()->getTimestamp()).' seconds');
    }
}
