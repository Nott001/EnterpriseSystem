<?php

declare(strict_types=1);

namespace Modules\Reporting\Domain;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * A report's business-date range (spec 11 §3, ADR 035 items 2 and 21). Presets: today, this_cutoff (1st–15th or
 * 16th–end of month), this_month, last_month, custom (from and to, at most 366 days). Dates are YYYY-MM-DD.
 */
final readonly class DateRange
{
    public const PRESETS = ['today', 'this_cutoff', 'this_month', 'last_month', 'custom'];

    public const MAX_CUSTOM_DAYS = 366;

    private function __construct(public string $preset, public string $from, public string $to) {}

    /** @throws DomainRuleViolation INVALID_DATE_RANGE */
    public static function resolve(?string $preset, ?string $from, ?string $to, string $today, string $defaultPreset = 'this_month'): self
    {
        $preset ??= ($from !== null || $to !== null) ? 'custom' : $defaultPreset;
        $day = new \DateTimeImmutable($today);

        return match ($preset) {
            'today' => new self($preset, $today, $today),
            'this_cutoff' => (int) $day->format('j') <= 15
                ? new self($preset, $day->format('Y-m-01'), $day->format('Y-m-15'))
                : new self($preset, $day->format('Y-m-16'), $day->format('Y-m-t')),
            'this_month' => new self($preset, $day->format('Y-m-01'), $day->format('Y-m-t')),
            'last_month' => new self($preset, $day->modify('first day of last month')->format('Y-m-d'), $day->modify('last day of last month')->format('Y-m-d')),
            'custom' => self::custom($from, $to),
            default => throw new DomainRuleViolation('INVALID_DATE_RANGE', 'The date range preset must be one of '.implode(', ', self::PRESETS).'.'),
        };
    }

    /** @return int Days in the range, both ends included. */
    public function days(): int
    {
        return (int) (new \DateTimeImmutable($this->from))->diff(new \DateTimeImmutable($this->to))->days + 1;
    }

    private static function custom(?string $from, ?string $to): self
    {
        if (! self::isDate($from) || ! self::isDate($to)) {
            throw new DomainRuleViolation('INVALID_DATE_RANGE', 'A custom range needs a from and a to date (YYYY-MM-DD).');
        }
        /** @var string $from */
        /** @var string $to */
        if ($from > $to) {
            throw new DomainRuleViolation('INVALID_DATE_RANGE', 'The from date must be on or before the to date.');
        }
        $range = new self('custom', $from, $to);
        if ($range->days() > self::MAX_CUSTOM_DAYS) {
            throw new DomainRuleViolation('INVALID_DATE_RANGE', 'A custom range can cover at most 366 days.');
        }

        return $range;
    }

    private static function isDate(?string $value): bool
    {
        if ($value === null) {
            return false;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
