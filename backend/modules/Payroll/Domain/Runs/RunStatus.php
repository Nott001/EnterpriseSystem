<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Runs;

/**
 * DRAFT ─compute─▶ COMPUTED ─submit─▶ SUBMITTED ─approve─▶ APPROVED ─release─▶ RELEASED (locked) (spec 10 §3).
 * Any input edit sends DRAFT or COMPUTED back to DRAFT; reject sends SUBMITTED (or APPROVED) back to DRAFT.
 */
enum RunStatus: string
{
    case Draft = 'draft';
    case Computed = 'computed';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Released = 'released';

    /** Inputs may change, entries may be computed and synced. */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Computed;
    }
}
