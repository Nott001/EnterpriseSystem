<?php

declare(strict_types=1);

namespace Modules\Sales\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Identity\Contracts\DemoActor;
use Modules\Identity\Contracts\SessionTerminal;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Sales\Application\ReadingBuilder;
use Modules\Sales\Application\Sales;
use Modules\Sales\Application\Shifts;
use Modules\Sales\Domain\Denominations;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use RuntimeException;

/**
 * POS trading for the staging demo (ADR 038): a shift a day on each demo terminal for the last $days days, with
 * sales at shop hours, sold as the demo cashiers through the same quote, sale and shift services as the till. Prices,
 * VAT, receipt numbers and the cash ledger are the real ones; each shift closes with a count of the expected cash.
 * The clock is set back for each day, so dates and reports look like a month of business. Run after
 * CatalogDemoExtrasSeeder. Runs once: it stops if any sale exists.
 */
final class SalesDemoSeeder extends Seeder
{
    /** terminal code => cashiers taking turns by day */
    private const CASHIERS = ['T01' => ['demo.cashier1', 'demo.cashier2'], 'T02' => ['demo.cashier3']];

    private const FLOAT = 200_000; // ₱2,000.00

    public int $days = 30;

    /** Sales per terminal per day: from, to. */
    public int $minSales = 8;

    public int $maxSales = 22;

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
        // Each business day opens at 08:00 in Manila (00:00 UTC).
        $firstDay = $realClock->now()->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0)->modify("-{$this->days} days");
        $clock = new FrozenClock($firstDay);
        app()->instance(Clock::class, $clock);

        try {
            // Resolved after the clock swap, so they stamp the demo day.
            $shifts = app(Shifts::class);
            $sales = app(Sales::class);
            $terminals = $this->terminals($catalog, $users);

            for ($day = 0; $day < $this->days; $day++) {
                foreach ($terminals as $code => $terminalUlid) {
                    $cashiers = self::CASHIERS[$code];
                    $this->moveTo($clock, $firstDay->modify("+{$day} days")->modify('+'.mt_rand(0, 20).' minutes'));
                    $actor->actAs($cashiers[$day % count($cashiers)]);
                    $session->bind($terminalUlid);
                    $shift = $shifts->open(self::FLOAT);
                    $menu = $this->menu($catalog, $terminalUlid);
                    $count = mt_rand($this->minSales, $this->maxSales);
                    for ($i = 0; $i < $count; $i++) {
                        $clock->advance('+'.mt_rand(8, 30).' minutes');
                        $this->sell($sales, $menu);
                    }
                    $clock->advance('+15 minutes');
                    $shifts->close($shift->ulid, $this->counts(ReadingBuilder::ledger($shifts->find($shift->ulid))->expected()), null, null);
                }
            }
        } finally {
            app()->instance(Clock::class, $realClock);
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
     * What a cashier can ring up on the terminal: every item on every page of each published profile.
     *
     * @return list<array{profile: string, lines: list<array{product_id: string, page_id: string, modifier_option_ids: list<string>}>}>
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
                        if ((int) $group['min_select'] > 0 && ($group['options'] ?? []) !== []) {
                            $options[] = (string) $group['options'][mt_rand(0, count($group['options']) - 1)]['id'];
                        }
                    }
                    $lines[] = ['product_id' => (string) $item['product_id'], 'page_id' => (string) $page['id'], 'modifier_option_ids' => $options];
                }
            }
            if ($lines !== []) {
                $menu[] = ['profile' => (string) $profile['id'], 'lines' => $lines];
            }
        }

        return $menu !== [] ? $menu : throw new RuntimeException("Terminal {$terminalUlid} has nothing published to sell.");
    }

    /** @param list<array{profile: string, lines: list<array{product_id: string, page_id: string, modifier_option_ids: list<string>}>}> $menu */
    private function sell(Sales $sales, array $menu): void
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
            $lines[] = $line + ['qty' => mt_rand(1, 3)];
        }
        $due = $sales->quote($profile['profile'], $lines, null)->totals->amountDueCentavos;
        // Most customers hand over a round amount; the till gives change.
        $tendered = mt_rand(1, 100) <= 60 ? (int) (ceil($due / 10_000) * 10_000) : $due;
        $sales->complete($profile['profile'], $lines, [['method' => 'CASH', 'amount_centavos' => $tendered]], $due);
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
