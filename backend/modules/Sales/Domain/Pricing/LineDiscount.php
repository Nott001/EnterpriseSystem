<?php

declare(strict_types=1);

namespace Modules\Sales\Domain\Pricing;

/** A discount type chosen for a line, as the published snapshot defines it (spec 09 §3.2). */
final readonly class LineDiscount
{
    public const NONE = 'none';

    public const PERCENT_LINE = 'percent_line';

    public const STATUTORY = 'statutory_senior_pwd';

    /** Applied automatically to bundle lines; never chosen. */
    public const BUNDLE = 'bundle';

    public function __construct(
        public string $code,
        public string $kind,
        public int $ratePpm,
        public bool $requiresReference,
    ) {}
}
