<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Projections;

use Illuminate\Support\Facades\DB;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Reporting\Domain\BusinessDate;
use Modules\Shared\Domain\Clock;

/**
 * rpt_headcount_daily for one date, recomputed from the roster (ADR 035 item 7): employees employed on the date
 * (hired on or before it, not separated before it) by department and employment status, with that day's hires and
 * separations. Rows with nothing to count are left out.
 */
final readonly class HeadcountProjection
{
    public function __construct(private EmployeeDirectory $employees, private Clock $clock) {}

    public function today(): string
    {
        return BusinessDate::of($this->clock->now()->format(DATE_ATOM), (string) config('reporting.timezone'));
    }

    public function recompute(string $date): void
    {
        $this->recomputeRange($date, $date);
    }

    /** Recomputes every date from $from to $to inclusive, reading the roster once. */
    public function recomputeRange(string $from, string $to): void
    {
        $roster = $this->employees->roster();
        for ($day = new \DateTimeImmutable($from); $day->format('Y-m-d') <= $to; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $rows = [];
            foreach ($roster as $e) {
                $key = $e['department_ulid'].'|'.$e['employment_status'];
                $rows[$key] ??= ['date' => $date, 'department_ulid' => $e['department_ulid'], 'status' => $e['employment_status'], 'headcount' => 0, 'hires' => 0, 'separations' => 0];
                if ($e['date_hired'] <= $date && ($e['date_separated'] === null || $e['date_separated'] >= $date)) {
                    $rows[$key]['headcount']++;
                }
                $rows[$key]['hires'] += $e['date_hired'] === $date ? 1 : 0;
                $rows[$key]['separations'] += $e['date_separated'] === $date ? 1 : 0;
            }
            $rows = array_values(array_filter($rows, fn (array $r) => $r['headcount'] + $r['hires'] + $r['separations'] > 0));
            ksort($rows);
            DB::transaction(function () use ($date, $rows): void {
                DB::table('rpt_headcount_daily')->where('date', $date)->delete();
                if ($rows !== []) {
                    DB::table('rpt_headcount_daily')->insert($rows);
                }
            });
        }
    }
}
