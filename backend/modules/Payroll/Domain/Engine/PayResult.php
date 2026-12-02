<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

/** The full breakdown of one pay entry (spec 10 §2). Every figure is a sum of rounded lines. */
final readonly class PayResult
{
    /**
     * @param  list<PayLine>  $lines
     * @param  list<string>  $warnings  non-blocking notes, as stable codes
     */
    public function __construct(
        public array $lines,
        public int $basicCentavos,
        public int $grossCentavos,
        public int $sssCentavos,
        public int $philhealthCentavos,
        public int $pagibigCentavos,
        public int $taxableCentavos,
        public int $taxCentavos,
        public int $loansCentavos,
        public int $savingsCentavos,
        public int $otherDeductionsCentavos,
        public int $totalDeductionsCentavos,
        public int $netCentavos,
        public ?string $error,
        public array $warnings,
    ) {}

    /** sss + philhealth + pagibig + tax (spec 10 §2.4). */
    public function contributionsTotalCentavos(): int
    {
        return $this->sssCentavos + $this->philhealthCentavos + $this->pagibigCentavos + $this->taxCentavos;
    }

    public function isBlocked(): bool
    {
        return $this->error !== null;
    }

    /** @return array<string, int|string|null> */
    public function totals(): array
    {
        return [
            'gross_centavos' => $this->grossCentavos,
            'sss_centavos' => $this->sssCentavos,
            'philhealth_centavos' => $this->philhealthCentavos,
            'pagibig_centavos' => $this->pagibigCentavos,
            'taxable_centavos' => $this->taxableCentavos,
            'tax_centavos' => $this->taxCentavos,
            'contributions_total_centavos' => $this->contributionsTotalCentavos(),
            'loans_centavos' => $this->loansCentavos,
            'savings_centavos' => $this->savingsCentavos,
            'other_deductions_centavos' => $this->otherDeductionsCentavos,
            'total_deductions_centavos' => $this->totalDeductionsCentavos,
            'net_centavos' => $this->netCentavos,
            'error' => $this->error,
        ];
    }
}
