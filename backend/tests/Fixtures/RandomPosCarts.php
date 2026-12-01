<?php

declare(strict_types=1);

namespace Tests\Fixtures;

/**
 * Seeded random carts for the cross-language property test (spec 09 acceptance 2, ADR 030 item 14). The cases in
 * /shared/fixtures/pos/random-carts.json are these carts with the PHP SaleCalculator's results; the JS calculator
 * must give the same result for each. `RandomPosCartsTest` fails when the file is out of date; regenerate it with
 * `docker compose exec -T php php tests/Fixtures/print-random-pos-carts.php > shared/fixtures/pos/random-carts.json`.
 */
final class RandomPosCarts
{
    public const SEEDS = [1, 7, 42, 2026, 90210];

    public const CARTS_PER_SEED = 40;

    private const DISCOUNTS = [
        null,
        ['code' => 'NONE', 'kind' => 'none', 'rate_ppm' => 0, 'requires_reference' => false],
        ['code' => 'SENIOR', 'kind' => 'percent_line', 'rate_ppm' => 300000, 'requires_reference' => false],
        ['code' => 'EMPLOYEE', 'kind' => 'percent_line', 'rate_ppm' => 150000, 'requires_reference' => false],
        ['code' => 'REGULAR', 'kind' => 'percent_line', 'rate_ppm' => 100000, 'requires_reference' => false],
        ['code' => 'SENIOR_PWD_STATUTORY', 'kind' => 'statutory_senior_pwd', 'rate_ppm' => 200000, 'requires_reference' => true],
    ];

    private int $state;

    private function __construct(int $seed)
    {
        $this->state = $seed & 0xFFFFFFFF;
    }

    /** @return list<array{name: string, input: array<string, mixed>, expected: mixed}> */
    public static function cases(): array
    {
        $run = FixtureRunners::map()['pos/sale'];
        $cases = [];
        foreach (self::SEEDS as $seed) {
            $random = new self($seed);
            for ($n = 1; $n <= self::CARTS_PER_SEED; $n++) {
                $input = $random->cart();
                $cases[] = ['name' => "seed {$seed} cart {$n}", 'input' => $input, 'expected' => $run($input)];
            }
        }

        return $cases;
    }

    /** @return array<string, mixed> */
    private function cart(): array
    {
        $vat = $this->int(0, 3) === 0 ? 'none' : 'vat_inclusive';
        $lines = [];
        $count = $this->int(1, 12);
        for ($i = 0; $i < $count; $i++) {
            $bundle = $this->int(0, 5) === 0;
            $eligible = ! $bundle && $this->int(0, 4) !== 0;
            $discount = self::DISCOUNTS[$this->int(0, count(self::DISCOUNTS) - 1)];
            // Mostly valid choices, with about one broken rule in eight lines.
            if ($this->int(0, 7) !== 0) {
                $kind = $discount['kind'] ?? 'none';
                if ($bundle || ! $eligible || ($kind === 'statutory_senior_pwd' && $vat === 'none')) {
                    $discount = $bundle ? null : self::DISCOUNTS[$this->int(0, 1)];
                }
            }
            $line = [
                'kind' => $bundle ? 'bundle' : 'item',
                'price_centavos' => $this->int(1, 2_000_000),
                'modifier_deltas_centavos' => $bundle ? [] : array_values(array_map(fn () => $this->int(0, 20_000), array_fill(0, $this->int(0, 2), 0))),
                'qty' => $this->int(0, 9) === 0 ? $this->int(10, 120) : $this->int(1, 5),
                'discount_eligible' => $eligible,
                'bundle_discount_ppm' => $bundle ? $this->int(0, 400_000) : null,
                'discount' => $discount,
            ];
            if (($discount['requires_reference'] ?? false) && $this->int(0, 9) !== 0) {
                $line['reference'] = 'SC-'.$this->int(1000, 99999);
            }
            $lines[] = $line;
        }
        $cart = ['tax_mode' => $vat, 'vat_ppm' => $vat === 'none' ? 0 : 120000, 'lines' => $lines];
        $quote = FixtureRunners::map()['pos/sale']($cart);
        if ($this->int(0, 2) !== 0 && ! isset($quote['error'])) {
            $due = $quote['amount_due_centavos'];
            $noncash = $due > 0 && $this->int(0, 2) === 0 ? $this->int(1, $due) : 0;
            $cash = max(0, $due - $noncash) + $this->int(0, 100_000);
            if ($this->int(0, 7) === 0) {
                $cash = max(0, intdiv($cash, 2)); // sometimes short
            }
            $payments = [];
            if ($noncash > 0) {
                $payments[] = ['method' => $this->int(0, 1) === 0 ? 'CARD_EXTERNAL' : 'EWALLET_EXTERNAL', 'amount_centavos' => $noncash + ($this->int(0, 9) === 0 ? $this->int(1, 50_000) : 0)];
            }
            if ($cash > 0) {
                $payments[] = ['method' => 'CASH', 'amount_centavos' => $cash];
            }
            $cart['payments'] = $payments;
        }

        return $cart;
    }

    /** Mulberry32: tiny, seedable and identical on every PHP build. */
    private function next(): int
    {
        $this->state = ($this->state + 0x6D2B79F5) & 0xFFFFFFFF;
        $t = $this->state;
        $t = $this->imul($t ^ ($t >> 15), $t | 1);
        $t ^= ($t + $this->imul($t ^ ($t >> 7), $t | 61)) & 0xFFFFFFFF;

        return ($t ^ ($t >> 14)) & 0xFFFFFFFF;
    }

    private function int(int $min, int $max): int
    {
        return $min + ($this->next() % ($max - $min + 1));
    }

    private function imul(int $a, int $b): int
    {
        return (($a & 0xFFFF) * $b + ((($a >> 16) * $b & 0xFFFF) << 16)) & 0xFFFFFFFF;
    }
}
