<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\RuleSets;

use Modules\Payroll\Application\PayrollErrors;
use Modules\Payroll\Infrastructure\Persistence\RuleSetRecord;

/**
 * The rule set a new run uses (ADR 034 item 12): the active rule set with the latest `effective_from` on or before
 * the period's end date and a `periods_per_year` matching the group; on a tie the latest `activated_at` wins.
 * An override names any active or retired rule set with a matching `periods_per_year`.
 */
final readonly class RuleSetPicker
{
    /** SEMI_MONTHLY → 24, MONTHLY → 12. */
    public static function periodsPerYear(string $payrollGroup): int
    {
        return $payrollGroup === 'MONTHLY' ? 12 : 24;
    }

    public function pick(string $payrollGroup, string $periodEnd, ?string $overrideUlid = null): RuleSetRecord
    {
        $ppy = self::periodsPerYear($payrollGroup);
        if ($overrideUlid !== null) {
            $record = RuleSetRecord::query()->where('ulid', $overrideUlid)->whereIn('status', [RuleSets::ACTIVE, RuleSets::RETIRED])->first();
            if ($record === null) {
                throw PayrollErrors::field('rule_set_id', 'Choose an active or retired rule set.');
            }
            if ((int) ($record->definition['periods_per_year'] ?? 0) !== $ppy) {
                throw PayrollErrors::field('rule_set_id', "This rule set is for {$record->definition['periods_per_year']} pay periods a year; this group has {$ppy}.");
            }

            return $record;
        }

        $candidates = RuleSetRecord::query()
            ->where('status', RuleSets::ACTIVE)
            ->where('effective_from', '<=', $periodEnd)
            ->orderByDesc('effective_from')->orderByDesc('activated_at')->orderByDesc('id')
            ->get();
        foreach ($candidates as $record) {
            if ((int) ($record->definition['periods_per_year'] ?? 0) === $ppy) {
                return $record;
            }
        }

        throw PayrollErrors::noRuleSetEffective();
    }
}
