<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

/** A parsed, validated rule-set definition (spec 10 §2.2). Build it with `RuleSetValidator::parse()`. */
final readonly class RuleSet
{
    public function __construct(
        public int $periodsPerYear,
        public BasisMode $basisMode,
        public Contribution $sss,
        public Contribution $philhealth,
        public Contribution $pagibig,
        public TaxTable $tax,
    ) {}

    /** True when contributions are projected to a month and split over two cut-offs. */
    public function splitsMonthly(): bool
    {
        return $this->basisMode === BasisMode::MonthlyProjected && $this->periodsPerYear === 24;
    }
}
