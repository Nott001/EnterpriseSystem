<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\RetentionCategory;
use Modules\Shared\Application\Privacy\RetentionRules;

/** Reads the active version of one retention rule (ADR 036 items 13–15). */
final readonly class DatabaseRetentionRules implements RetentionRules
{
    public function active(string $category): ?RetentionCategory
    {
        $row = DB::table('prv_retention_rules')
            ->where('category', $category)
            ->where('active', true)
            ->first();

        if ($row === null) {
            return null;
        }

        return new RetentionCategory(
            (string) $row->category,
            (int) $row->retain_days,
            (string) $row->action,
            (string) $row->basis_note,
            (int) $row->version,
        );
    }
}
