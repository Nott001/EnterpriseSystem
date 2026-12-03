<?php

declare(strict_types=1);

namespace Modules\Reporting\Domain;

/** The calendar date of a UTC instant in the business timezone (ADR 035 item 2), and a date's UTC bounds. */
final class BusinessDate
{
    public static function of(string $isoInstant, string $timezone): string
    {
        return (new \DateTimeImmutable($isoInstant))->setTimezone(new \DateTimeZone($timezone))->format('Y-m-d');
    }

    /** @return array{0: string, 1: string} [from, to) in ISO 8601 UTC for the business dates $from…$to inclusive. */
    public static function utcBounds(string $from, string $to, string $timezone): array
    {
        $zone = new \DateTimeZone($timezone);
        $utc = new \DateTimeZone('UTC');
        $start = (new \DateTimeImmutable($from.' 00:00:00', $zone))->setTimezone($utc);
        $end = (new \DateTimeImmutable($to.' 00:00:00', $zone))->modify('+1 day')->setTimezone($utc);

        return [$start->format('Y-m-d\TH:i:s\Z'), $end->format('Y-m-d\TH:i:s\Z')];
    }
}
