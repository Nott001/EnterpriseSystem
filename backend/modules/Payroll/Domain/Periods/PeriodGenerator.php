<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Periods;

/**
 * Pay periods for a year (spec 10 §3, ADR 034 item 3). Semi-monthly: 1st–15th (code `YYYY-MM-A`, pay date the 15th)
 * and 16th–end (`YYYY-MM-B`, pay date the last day). Monthly: the whole month (`YYYY-MM`, pay date the last day).
 * A pay date on a weekend moves to the Friday before unless the rule is "keep". Holidays are out of scope.
 */
final class PeriodGenerator
{
    /** @return list<array{code: string, start_date: string, end_date: string, pay_date: string, cutoff_index: int}> */
    public static function forYear(int $year, string $payrollGroup, bool $moveWeekendPayDates = true): array
    {
        $periods = [];
        for ($month = 1; $month <= 12; $month++) {
            $first = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new \DateTimeZone('UTC'));
            $last = $first->modify('last day of this month');
            $prefix = $first->format('Y-m');
            if ($payrollGroup === 'MONTHLY') {
                $periods[] = self::period($prefix, $first, $last, $last, 1, $moveWeekendPayDates);

                continue;
            }
            $fifteenth = $first->setDate($year, $month, 15);
            $periods[] = self::period($prefix.'-A', $first, $fifteenth, $fifteenth, 1, $moveWeekendPayDates);
            $periods[] = self::period($prefix.'-B', $fifteenth->modify('+1 day'), $last, $last, 2, $moveWeekendPayDates);
        }

        return $periods;
    }

    public static function payDate(\DateTimeImmutable $date, bool $moveWeekendPayDates): \DateTimeImmutable
    {
        if (! $moveWeekendPayDates) {
            return $date;
        }

        return match ((int) $date->format('N')) {
            6 => $date->modify('-1 day'),
            7 => $date->modify('-2 days'),
            default => $date,
        };
    }

    /** @return array{code: string, start_date: string, end_date: string, pay_date: string, cutoff_index: int} */
    private static function period(string $code, \DateTimeImmutable $start, \DateTimeImmutable $end, \DateTimeImmutable $pay, int $cutoff, bool $move): array
    {
        return [
            'code' => $code, 'start_date' => $start->format('Y-m-d'), 'end_date' => $end->format('Y-m-d'),
            'pay_date' => self::payDate($pay, $move)->format('Y-m-d'), 'cutoff_index' => $cutoff,
        ];
    }
}
