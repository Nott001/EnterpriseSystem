<?php

declare(strict_types=1);

namespace Modules\Privacy\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * DSAR due dates (ADR 037 item 5): N working days (Monday to Friday) after the receipt date in the business
 * timezone, ending at the last moment of the last day. There is no holiday calendar; the DPO extends instead.
 */
final class WorkingDays
{
    public static function dueAt(DateTimeImmutable $receivedAt, int $days, string $timezone): DateTimeImmutable
    {
        $local = $receivedAt->setTimezone(new DateTimeZone($timezone))->setTime(0, 0);
        $counted = 0;
        while ($counted < $days) {
            $local = $local->modify('+1 day');
            if ((int) $local->format('N') <= 5) {
                $counted++;
            }
        }

        return $local->setTime(23, 59, 59, 999999)->setTimezone(new DateTimeZone('UTC'));
    }
}
