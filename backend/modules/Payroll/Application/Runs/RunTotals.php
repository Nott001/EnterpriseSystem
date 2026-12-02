<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Runs;

use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\RunRecord;

/** A run's headcount and totals: sums of its entries (spec 10 §5). */
final class RunTotals
{
    public const RESULT_COLUMNS = [
        'gross_centavos', 'sss_centavos', 'philhealth_centavos', 'pagibig_centavos', 'taxable_centavos', 'tax_centavos',
        'loans_centavos', 'other_deductions_centavos', 'total_deductions_centavos', 'net_centavos',
    ];

    /** Sets the totals on $run without saving it. */
    public static function refresh(RunRecord $run): void
    {
        $sums = EntryRecord::query()->where('run_id', $run->id)
            ->selectRaw('COUNT(*) AS headcount, COALESCE(SUM(gross_centavos), 0) AS gross, COALESCE(SUM(total_deductions_centavos), 0) AS deductions, COALESCE(SUM(net_centavos), 0) AS net')
            ->toBase()->first();
        $run->headcount = (int) ($sums->headcount ?? 0);
        $run->gross_centavos = (int) ($sums->gross ?? 0);
        $run->deductions_centavos = (int) ($sums->deductions ?? 0);
        $run->net_centavos = (int) ($sums->net ?? 0);
    }
}
