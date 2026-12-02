<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Runs;

/**
 * ADR 034 item 5 (AC-05): whoever approves, rejects or releases a run must not be its creator, its submitter or
 * anyone who edited an entry in it. Approving a run that contains your own entry is allowed.
 */
final class SegregationOfDuties
{
    /** @param list<string> $editors */
    public static function allows(string $actor, string $creator, ?string $submitter, array $editors): bool
    {
        return $actor !== $creator && $actor !== $submitter && ! in_array($actor, $editors, true);
    }
}
