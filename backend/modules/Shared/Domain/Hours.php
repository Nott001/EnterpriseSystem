<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** A duration in hundredths of an hour (7.50 h = 750), 0.00–999.99. */
final readonly class Hours
{
    public const int MAX_X100 = 99_999;

    public function __construct(public int $x100)
    {
        if ($x100 < 0 || $x100 > self::MAX_X100) {
            throw new DomainRuleViolation(
                'HOURS_OUT_OF_RANGE',
                'Hours must be between 0.00 and 999.99.',
                ['x100' => $x100],
            );
        }
    }

    /** `7.50` */
    public function format(): string
    {
        return intdiv($this->x100, 100).'.'.str_pad((string) ($this->x100 % 100), 2, '0', STR_PAD_LEFT);
    }
}
