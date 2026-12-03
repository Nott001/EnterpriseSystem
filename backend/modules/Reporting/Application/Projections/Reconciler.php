<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Projections;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Payroll\Contracts\PayrollReader;
use Modules\Reporting\Domain\BusinessDate;
use Modules\Sales\Contracts\SalesReader;

/**
 * The nightly reconciliation (spec 11 §2, ADR 035 item 8): a business day's projection sums against the source
 * modules' totals. A mismatch is logged at error level for the CloudWatch alarm (LOG-05) and audited as failed.
 */
final readonly class Reconciler
{
    public function __construct(private SalesReader $sales, private PayrollReader $payroll, private AuditLogger $audit) {}

    /** @return array<string, array{projection: int, source: int}> The mismatched figures; empty when they agree. */
    public function day(string $date): array
    {
        [$from, $to] = BusinessDate::utcBounds($date, $date, (string) config('reporting.timezone'));
        $source = $this->sales->totals($from, $to);
        $projected = DB::table('rpt_sales_daily')->where('date', $date)->selectRaw('COALESCE(SUM(sale_count), 0) AS sale_count,
            COALESCE(SUM(gross_centavos), 0) AS gross_centavos, COALESCE(SUM(discount_centavos), 0) AS discount_centavos,
            COALESCE(SUM(net_centavos), 0) AS net_centavos, COALESCE(SUM(void_count), 0) AS void_count,
            COALESCE(SUM(refund_count), 0) AS refund_count, COALESCE(SUM(refund_centavos), 0) AS refund_centavos')->first();
        $pay = $this->payroll->remittance($date, $date);
        $payProjected = DB::table('rpt_payroll_entries')->where('pay_date', $date)->selectRaw('COUNT(*) AS entries,
            COALESCE(SUM(gross_centavos), 0) AS gross, COALESCE(SUM(sss_centavos), 0) AS sss, COALESCE(SUM(philhealth_centavos), 0) AS ph,
            COALESCE(SUM(pagibig_centavos), 0) AS pi, COALESCE(SUM(tax_centavos), 0) AS tax, COALESCE(SUM(net_centavos), 0) AS net')->first();

        $pairs = [];
        foreach ($source as $figure => $value) {
            $pairs['sales.'.$figure] = [(int) ($projected->{$figure} ?? 0), $value];
        }
        foreach (['entries' => $pay->entries, 'gross' => $pay->grossCentavos, 'sss' => $pay->sssCentavos, 'ph' => $pay->philhealthCentavos,
            'pi' => $pay->pagibigCentavos, 'tax' => $pay->taxCentavos, 'net' => $pay->netCentavos] as $figure => $value) {
            $pairs['payroll.'.$figure] = [(int) ($payProjected->{$figure} ?? 0), $value];
        }
        $mismatches = [];
        foreach ($pairs as $figure => [$projection, $value]) {
            if ($projection !== $value) {
                $mismatches[$figure] = ['projection' => $projection, 'source' => $value];
            }
        }

        if ($mismatches !== []) {
            Log::error('reporting.reconciliation_mismatch', ['date' => $date, 'mismatches' => $mismatches]);
        }
        $this->audit->record('reporting.reconciled', new AuditSubject('report_projection'), [], ['date' => $date, 'mismatches' => $mismatches], null,
            $mismatches === [] ? AuditOutcome::Success : AuditOutcome::Failed);

        return $mismatches;
    }
}
