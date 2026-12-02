<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Runs;

use Modules\Payroll\Application\PayrollErrors;
use Modules\Payroll\Application\RuleSets\RuleSets;
use Modules\Payroll\Domain\Engine\InputLine;
use Modules\Payroll\Domain\Engine\PayCalculator;
use Modules\Payroll\Domain\Engine\PayInputs;
use Modules\Payroll\Domain\Engine\PayResult;
use Modules\Payroll\Domain\Engine\PriorCutoff;
use Modules\Payroll\Domain\Engine\PriorCutoffContext;
use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\PeriodRecord;
use Modules\Payroll\Infrastructure\Persistence\RuleSetRecord;
use Modules\Payroll\Infrastructure\Persistence\RunRecord;
use Modules\Settings\Contracts\SettingsReader;

/**
 * The stateless preview (spec 10 §6): the engine on the given inputs, nothing saved. With `entry_id` the rule set
 * and the cut-off 2 context come from that entry's run, so the entry drawer previews exactly what compute will store.
 */
final readonly class PreviewPay
{
    public function __construct(private PayCalculator $calculator, private SettingsReader $settings) {}

    /**
     * @param  array{
     *     rule_set_id?: string|null, entry_id?: string|null, cutoff_index?: int|null,
     *     prior_cutoff?: array{gross_centavos: int, basic_centavos: int, sss_centavos: int, philhealth_centavos: int, pagibig_centavos: int}|null,
     *     inputs: array<string, mixed>
     * }  $request
     */
    public function preview(array $request): PayResult
    {
        $entryUlid = $request['entry_id'] ?? null;
        if ($entryUlid !== null) {
            $entry = EntryRecord::query()->where('ulid', $entryUlid)->first() ?? throw PayrollErrors::field('entry_id', 'Choose a pay entry.');
            $run = RunRecord::query()->findOrFail($entry->run_id);
            $record = RuleSetRecord::query()->findOrFail($run->rule_set_id);
            $period = PeriodRecord::query()->findOrFail($run->period_id);
            $context = $period->cutoff_index === 2
                ? PriorCutoffContext::secondCutoff(RunComputer::priorCutoffs($period)[$entry->employee_ulid] ?? null)
                : PriorCutoffContext::firstCutoff();
        } else {
            $record = RuleSetRecord::query()->where('ulid', (string) ($request['rule_set_id'] ?? ''))->first()
                ?? throw PayrollErrors::field('rule_set_id', 'Choose a rule set.');
            $prior = $request['prior_cutoff'] ?? null;
            $context = ($request['cutoff_index'] ?? 1) === 2
                ? PriorCutoffContext::secondCutoff($prior === null ? null : new PriorCutoff(
                    $prior['gross_centavos'], $prior['basic_centavos'], $prior['sss_centavos'], $prior['philhealth_centavos'], $prior['pagibig_centavos'],
                ))
                : PriorCutoffContext::firstCutoff();
        }

        return $this->calculator->compute($this->inputs($request['inputs']), RuleSets::parse($record), $context);
    }

    /** @param array<string, mixed> $in */
    private function inputs(array $in): PayInputs
    {
        $lines = function (string $key, callable $label, string $defaultCode = 'LINE') use ($in): array {
            $out = [];
            foreach (is_array($in[$key] ?? null) ? $in[$key] : [] as $line) {
                $code = (string) ($line['code'] ?? $defaultCode);
                $out[] = new InputLine($code, $label($line, $code), (int) $line['amount_centavos'], null, null, isset($line['note']) ? (string) $line['note'] : null);
            }

            return $out;
        };
        $labelled = fn (array $line, string $code): string => (string) ($line['label'] ?? $code);
        $other = fn (array $line, string $code): string => (string) $this->settings->get('payroll', 'other_deduction_label_'.substr($code, -1));

        return new PayInputs(
            basicRateCentavos: (int) ($in['basic_rate_centavos'] ?? 0), basicHoursX100: (int) ($in['basic_hours_x100'] ?? 0),
            honorariumRateCentavos: (int) ($in['honorarium_rate_centavos'] ?? 0), honorariumHoursX100: (int) ($in['honorarium_hours_x100'] ?? 0),
            otherRateCentavos: (int) ($in['other_rate_centavos'] ?? 0), otherHoursX100: (int) ($in['other_hours_x100'] ?? 0),
            adjustments: $lines('adjustments', fn (array $l, string $c) => (string) ($l['label'] ?? 'Adjustment'), 'ADJUSTMENT'),
            loans: $lines('loans', $labelled), savings: $lines('savings', $labelled), otherDeductions: $lines('other_deductions', $other),
        );
    }
}
