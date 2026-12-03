<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\LegalHolds;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** Reads the active holds once and hands the set to retention handlers and anonymizers. */
final readonly class HeldSubjectsQuery
{
    public function active(): HeldSubjects
    {
        /** @var array<string, list<string>> $held */
        $held = [];

        foreach (DB::table('prv_legal_holds')->whereNull('released_at')->get(['subject_type', 'subject_ulid']) as $row) {
            $held[(string) $row->subject_type][] = (string) $row->subject_ulid;
        }

        return new HeldSubjects($held);
    }
}
