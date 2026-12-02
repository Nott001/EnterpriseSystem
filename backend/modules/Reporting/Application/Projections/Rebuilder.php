<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Projections;

use Illuminate\Support\Facades\DB;
use Modules\Payroll\Contracts\PayrollReader;
use Modules\Reporting\Domain\BusinessDate;
use Modules\Sales\Contracts\SalesReader;

/**
 * reporting:rebuild (spec 11 §2, ADR 035 item 6). Each business day is rebuilt in one transaction: its rows and the
 * markers of its facts are deleted, then the facts are replayed through the same projection code the listeners
 * use, which writes the markers again. A late or repeated event for a rebuilt fact is then skipped.
 */
final readonly class Rebuilder
{
    private const PAGE = 500;

    public function __construct(
        private SalesReader $salesReader,
        private PayrollReader $payroll,
        private SalesProjection $sales,
        private PayrollProjection $payrollProjection,
        private HeadcountProjection $headcount,
        private ProcessedEvents $processed,
    ) {}

    /** @return int The number of facts replayed. */
    public function salesDay(string $date): int
    {
        [$from, $to] = BusinessDate::utcBounds($date, $date, (string) config('reporting.timezone'));

        return DB::transaction(function () use ($date, $from, $to): int {
            $sales = [];
            for ($after = null; ($page = $this->salesReader->sales($from, $to, $after, self::PAGE)) !== []; $after = end($page)->id) {
                array_push($sales, ...$page);
            }
            $refunds = [];
            for ($after = null; ($page = $this->salesReader->refunds($from, $to, $after, self::PAGE)) !== []; $after = end($page)['id']) {
                array_push($refunds, ...$page);
            }
            foreach (SalesProjectionStore::TABLES as $table) {
                DB::table($table)->where('date', $date)->delete();
            }
            $saleIds = array_map(fn ($s) => $s->id, $sales);
            $this->processed->forget($saleIds, SalesProjection::COMPLETED);
            $this->processed->forget($saleIds, SalesProjection::VOIDED);
            $this->processed->forget(array_map(fn (array $r): string => $r['id'], $refunds), SalesProjection::REFUNDED);

            foreach ($sales as $sale) {
                $this->sales->completed($sale->id, $sale);
                if ($sale->status === 'voided') {
                    $this->sales->voided($sale->id, $sale);
                }
            }
            foreach ($refunds as $refund) {
                $this->sales->refunded($refund['id']);
            }

            return count($sales) + count($refunds);
        });
    }

    /** Released runs with a pay date in the range. @return int The number of entries projected. */
    public function payroll(string $from, string $to): int
    {
        return DB::transaction(function () use ($from, $to): int {
            $stale = array_values(DB::table('rpt_payroll_entries')->whereBetween('pay_date', [$from, $to])->pluck('entry_ulid')->map(fn ($u) => (string) $u)->all());
            DB::table('rpt_payroll_entries')->whereBetween('pay_date', [$from, $to])->delete();
            $this->processed->forget($stale, PayrollProjection::RELEASED);
            $count = 0;
            foreach ($this->payroll->releasedRuns($from, $to) as $run) {
                $entries = array_map(fn ($e) => $e->ulid, $this->payroll->entries($run->ulid));
                $this->processed->forget($entries, PayrollProjection::RELEASED);
                $this->payrollProjection->released($run->ulid);
                $count += count($entries);
            }

            return $count;
        });
    }

    public function headcount(string $from, string $to): void
    {
        $this->headcount->recomputeRange($from, $to);
    }
}
