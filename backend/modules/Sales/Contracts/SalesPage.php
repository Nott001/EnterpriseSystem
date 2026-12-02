<?php

declare(strict_types=1);

namespace Modules\Sales\Contracts;

/** One page of report rows, the size of the whole filtered set, and totals over the whole filtered set. */
final readonly class SalesPage
{
    /**
     * @param  list<array<string, mixed>>  $rows  Money in centavos; times ISO 8601 UTC.
     * @param  array<string, int>  $totals
     */
    public function __construct(public array $rows, public int $total, public array $totals) {}

    /** @param array<string, int> $totals */
    public static function empty(array $totals): self
    {
        return new self([], 0, $totals);
    }
}
