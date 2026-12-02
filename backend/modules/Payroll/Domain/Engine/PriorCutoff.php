<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

/** What the released cut-off 1 entry of the same month based and deducted (spec 10 §2.3, ADR 034 item 6). */
final readonly class PriorCutoff
{
    public function __construct(
        public int $grossCentavos,
        public int $basicCentavos,
        public int $sssCentavos,
        public int $philhealthCentavos,
        public int $pagibigCentavos,
    ) {}
}
