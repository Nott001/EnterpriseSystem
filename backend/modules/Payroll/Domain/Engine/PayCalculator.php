<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

use Modules\Shared\Domain\Math;

/**
 * The payroll engine (spec 10 §2): pure, deterministic, no I/O. Payroll math exists only here; the UI previews
 * it through the preview endpoint (01 §7). Each line is rounded, then lines are summed, so a payslip always adds up.
 */
final class PayCalculator
{
    public const NET_NEGATIVE = 'NET_NEGATIVE';

    public function compute(PayInputs $in, RuleSet $rules, PriorCutoffContext $context): PayResult
    {
        $lines = [];
        $warnings = [];

        $basic = self::earning($in->basicRateCentavos, $in->basicHoursX100);
        $honorarium = self::earning($in->honorariumRateCentavos, $in->honorariumHoursX100);
        $other = self::earning($in->otherRateCentavos, $in->otherHoursX100);

        $lines[] = new PayLine(LineKind::Earning, 'BASIC', 'Basic pay', $basic, $in->basicHoursX100, $in->basicRateCentavos);
        if ($in->honorariumHoursX100 !== 0 || $honorarium !== 0) {
            $lines[] = new PayLine(LineKind::Earning, 'HONORARIUM', 'Honorarium', $honorarium, $in->honorariumHoursX100, $in->honorariumRateCentavos);
        }
        if ($in->otherHoursX100 !== 0 || $other !== 0) {
            $lines[] = new PayLine(LineKind::Earning, 'OTHER_INCOME', 'Other income', $other, $in->otherHoursX100, $in->otherRateCentavos);
        }

        $adjustments = 0;
        foreach ($in->adjustments as $line) {
            $adjustments = Math::checked($adjustments + $line->amountCentavos);
            $lines[] = self::userLine(LineKind::Adjustment, $line);
        }

        $gross = Math::checked($basic + $honorarium + $other + $adjustments);

        [$sss, $philhealth, $pagibig, $taxable, $tax] = [0, 0, 0, 0, 0];
        if ($gross >= 0) {
            $sss = $this->contribute('SSS', $rules->sss, $rules, $context, $basic, $gross, $warnings);
            $philhealth = $this->contribute('PHILHEALTH', $rules->philhealth, $rules, $context, $basic, $gross, $warnings);
            $pagibig = $this->contribute('PAGIBIG', $rules->pagibig, $rules, $context, $basic, $gross, $warnings);

            $taxable = $rules->tax->taxableBasis === TaxableBasis::Gross
                ? $gross
                : max(0, $gross - ($sss + $philhealth + $pagibig));
            $tax = $rules->tax->periodTax($taxable, $rules->periodsPerYear);
        }

        $lines[] = new PayLine(LineKind::Contribution, 'SSS', 'SSS', $sss);
        $lines[] = new PayLine(LineKind::Contribution, 'PHILHEALTH', 'PhilHealth', $philhealth);
        $lines[] = new PayLine(LineKind::Contribution, 'PAGIBIG', 'Pag-IBIG', $pagibig);
        $lines[] = new PayLine(LineKind::Tax, 'WITHHOLDING_TAX', 'Withholding tax', $tax);

        $loans = self::sum($in->loans, LineKind::Loan, $lines);
        $savings = self::sum($in->savings, LineKind::Savings, $lines);
        $others = self::sum($in->otherDeductions, LineKind::Other, $lines);

        $total = Math::checked($sss + $philhealth + $pagibig + $tax + $loans + $savings + $others);
        $net = Math::checked($gross - $total);

        return new PayResult(
            lines: $lines,
            basicCentavos: $basic,
            grossCentavos: $gross,
            sssCentavos: $sss,
            philhealthCentavos: $philhealth,
            pagibigCentavos: $pagibig,
            taxableCentavos: $taxable,
            taxCentavos: $tax,
            loansCentavos: $loans,
            savingsCentavos: $savings,
            otherDeductionsCentavos: $others,
            totalDeductionsCentavos: $total,
            netCentavos: $net,
            error: $gross < 0 || $net < 0 ? self::NET_NEGATIVE : null,
            warnings: $warnings,
        );
    }

    /**
     * The employee share deducted this period (spec 10 §2.3).
     *
     * @param  list<string>  $warnings
     */
    private function contribute(string $code, Contribution $method, RuleSet $rules, PriorCutoffContext $context, int $basic, int $gross, array &$warnings): int
    {
        $periodBasis = $method->basis() === Basis::Basic ? $basic : $gross;

        if (! $rules->splitsMonthly()) {
            // "period" deducts in full each period; "monthly_projected" over 12 periods is already monthly.
            return $method->amount($periodBasis);
        }

        $prior = $context->cutoffIndex === 2 ? $context->prior : null;
        if ($prior === null) {
            // Cut-off 1, or cut-off 2 without a cut-off 1 entry: project the month as twice this cut-off.
            return Math::divRoundHalfUp($method->amount(Math::checked($periodBasis * 2)), 2);
        }

        $priorBasis = $method->basis() === Basis::Basic ? $prior->basicCentavos : $prior->grossCentavos;
        $priorDeducted = match ($code) {
            'SSS' => $prior->sssCentavos,
            'PHILHEALTH' => $prior->philhealthCentavos,
            default => $prior->pagibigCentavos,
        };
        $trueUp = $method->amount(Math::checked($priorBasis + $periodBasis)) - $priorDeducted;
        if ($trueUp < 0) {
            $warnings[] = $code.'_TRUE_UP_BELOW_ZERO'; // cut-off 1 already deducted more than the month needs

            return 0;
        }

        return $trueUp;
    }

    private static function earning(int $rateCentavos, int $hoursX100): int
    {
        return Math::mulDivRoundHalfUp($rateCentavos, $hoursX100, 100);
    }

    /**
     * @param  list<InputLine>  $inputs
     * @param  list<PayLine>  $lines
     */
    private static function sum(array $inputs, LineKind $kind, array &$lines): int
    {
        $total = 0;
        foreach ($inputs as $line) {
            $total = Math::checked($total + $line->amountCentavos);
            $lines[] = self::userLine($kind, $line);
        }

        return $total;
    }

    private static function userLine(LineKind $kind, InputLine $line): PayLine
    {
        return new PayLine($kind, $line->code, $line->label, $line->amountCentavos,
            loanUlid: $line->loanUlid, referenceEntryUlid: $line->referenceEntryUlid, note: $line->note);
    }
}
