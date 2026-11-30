<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

/** An amount in Philippine pesos, held as integer centavos. Immutable. */
final readonly class Money
{
    public function __construct(public int $centavos) {}

    public static function zero(): self
    {
        return new self(0);
    }

    public function add(Money $o): self
    {
        return new self(Math::checked($this->centavos + $o->centavos));
    }

    public function subtract(Money $o): self
    {
        return new self(Math::checked($this->centavos - $o->centavos));
    }

    public function multiplyQty(int $qty): self
    {
        return new self(Math::checked($this->centavos * $qty));
    }

    /** centavos × ppm / 1,000,000, rounded half away from zero. */
    public function applyRate(Rate $r): self
    {
        return new self(Math::mulDivRoundHalfUp($this->centavos, $r->ppm, 1_000_000));
    }

    public function isNegative(): bool
    {
        return $this->centavos < 0;
    }

    /** `₱1,234.50`, or `-₱1,234.50` when negative. */
    public function format(): string
    {
        // intdiv and % keep the sign, and their magnitudes always fit (even for PHP_INT_MIN).
        $pesos = intdiv($this->centavos, 100);
        $cents = $this->centavos % 100;
        $pesoDigits = ltrim((string) $pesos, '-');
        $grouped = strrev(implode(',', str_split(strrev($pesoDigits), 3)));

        return ($this->isNegative() ? '-' : '').'₱'.$grouped.'.'.str_pad((string) abs($cents), 2, '0', STR_PAD_LEFT);
    }
}
