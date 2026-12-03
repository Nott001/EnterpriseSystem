<?php

declare(strict_types=1);

namespace Modules\Payroll\Application;

use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** The Payroll module's stable error codes (spec 10 §6, ADR 034 item 6). */
final class PayrollErrors
{
    public static function field(string $field, string $message, string $code = 'VALIDATION_FAILED'): DomainRuleViolation
    {
        return new DomainRuleViolation($code, $message, ['errors' => [$field => [$message]]]);
    }

    /** Re-roots a rule-set validation error under `definition.` so the field paths match the request body. */
    public static function underDefinition(DomainRuleViolation $e): DomainRuleViolation
    {
        $context = $e->context();
        $errors = is_array($context['errors'] ?? null) ? $context['errors'] : [];
        $prefixed = [];
        foreach ($errors as $path => $messages) {
            $prefixed['definition.'.$path] = $messages;
        }

        return new DomainRuleViolation($e->errorCode(), $e->getMessage(), ['errors' => $prefixed] + $context);
    }

    public static function ruleSetNotEditable(): Conflict
    {
        return new Conflict('RULESET_NOT_EDITABLE', 'Only a draft rule set can be changed. Clone it to make a new draft.');
    }

    public static function noRuleSetEffective(): DomainRuleViolation
    {
        return self::field('rule_set_id', 'No active rule set covers this period for this payroll group.', 'NO_RULESET_EFFECTIVE');
    }

    public static function runExists(): Conflict
    {
        return new Conflict('PAYRUN_EXISTS_FOR_PERIOD', 'This period already has a pay run.', ['errors' => ['period_id' => ['This period already has a pay run.']]]);
    }

    public static function invalidState(string $message): Conflict
    {
        return new Conflict('PAYRUN_INVALID_STATE', $message);
    }

    public static function released(): Conflict
    {
        return self::invalidState('This pay run is released and locked. Correct it with an adjustment line in a later run.');
    }

    public static function sod(string $message): Forbidden
    {
        return new Forbidden('PAYRUN_SOD_VIOLATION', $message);
    }

    public static function hasErrors(int $count): DomainRuleViolation
    {
        return new DomainRuleViolation('PAYRUN_HAS_ERRORS', $count === 1
            ? '1 entry is not computed or has an error. Fix it and compute again.'
            : "{$count} entries are not computed or have errors. Fix them and compute again.");
    }

    public static function priorCutoffNotReleased(): Conflict
    {
        return new Conflict('PRIOR_CUTOFF_NOT_RELEASED', "Release this month's first cut-off run before computing the second.");
    }
}
