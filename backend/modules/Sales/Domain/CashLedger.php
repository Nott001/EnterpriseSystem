<?php

declare(strict_types=1);

namespace Modules\Sales\Domain;

use Modules\Shared\Domain\Math;

/**
 * The drawer's expected cash (spec 09 §4): opening float + cash received − change given − cash refunds
 * + paid-in − paid-out − cash returned by voids.
 */
final class CashLedger
{
    public const TYPES = ['sale_in', 'change_out', 'refund_out', 'paid_in', 'paid_out', 'void_out'];

    private const SIGN = ['sale_in' => 1, 'paid_in' => 1, 'change_out' => -1, 'refund_out' => -1, 'paid_out' => -1, 'void_out' => -1];

    /** @var array<string, int> */
    private array $sums;

    public function __construct(private readonly int $openingFloatCentavos)
    {
        $this->sums = array_fill_keys(self::TYPES, 0);
    }

    public function add(string $type, int $amountCentavos): void
    {
        $this->sums[$type] = Math::checked($this->sums[$type] + $amountCentavos);
    }

    public function expected(): int
    {
        $expected = $this->openingFloatCentavos;
        foreach ($this->sums as $type => $sum) {
            $expected = Math::checked($expected + self::SIGN[$type] * $sum);
        }

        return $expected;
    }

    /** @return array<string, int> */
    public function sums(): array
    {
        return $this->sums;
    }
}
