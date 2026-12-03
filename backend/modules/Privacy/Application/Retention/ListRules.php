<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Retention;

use Illuminate\Support\Facades\DB;
use Modules\Privacy\Domain\RetentionRule;

/** GET /privacy/retention-rules: the active version of every category. */
final readonly class ListRules
{
    /** @return list<RetentionRule> */
    public function all(): array
    {
        $rules = DB::table('prv_retention_rules')
            ->where('active', true)
            ->orderBy('category')
            ->get()
            ->map(static fn (object $row): RetentionRule => new RetentionRule(
                (string) $row->category,
                (int) $row->retain_days,
                (string) $row->action,
                (string) $row->basis_note,
                (int) $row->version,
            ))
            ->values()
            ->all();

        return array_values($rules);
    }
}
