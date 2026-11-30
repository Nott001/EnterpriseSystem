<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** A rate in parts per million (30% = 300000). 0–100% unless above-one is explicitly allowed. */
final readonly class Rate
{
    public const int ONE = 1_000_000;

    public function __construct(public int $ppm, bool $allowAboveOne = false)
    {
        if ($ppm < 0 || (! $allowAboveOne && $ppm > self::ONE)) {
            throw new DomainRuleViolation(
                'RATE_OUT_OF_RANGE',
                $allowAboveOne ? 'The rate cannot be negative.' : 'The rate must be between 0% and 100%.',
                ['ppm' => $ppm],
            );
        }
    }

    /** `30%`, `1.375%`, `3.63%`: up to four decimals, trailing zeros trimmed. */
    public function format(): string
    {
        $whole = intdiv($this->ppm, 10_000);
        $fraction = rtrim(str_pad((string) ($this->ppm % 10_000), 4, '0', STR_PAD_LEFT), '0');

        return $whole.($fraction === '' ? '' : '.'.$fraction).'%';
    }
}
