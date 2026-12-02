<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

/**
 * Which cut-off of the month is being computed, and cut-off 1's figures when cut-off 2 trues up the month
 * (spec 10 §2.3). Ignored unless the rule set projects contributions monthly over 24 periods.
 */
final readonly class PriorCutoffContext
{
    private function __construct(
        public int $cutoffIndex,
        public ?PriorCutoff $prior,
    ) {}

    public static function firstCutoff(): self
    {
        return new self(1, null);
    }

    /** $prior is null when there is no cut-off 1 entry for the employee that month (the ×2 fallback). */
    public static function secondCutoff(?PriorCutoff $prior): self
    {
        return new self(2, $prior);
    }
}
