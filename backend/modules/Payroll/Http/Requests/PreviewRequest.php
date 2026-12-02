<?php

declare(strict_types=1);

namespace Modules\Payroll\Http\Requests;

use Modules\Payroll\Domain\Runs\LineOrder;
use Modules\Shared\Http\StrictFormRequest;

/** `POST /payroll/preview`: `rule_set_id` (or `entry_id`), `inputs`, and for cut-off 2 `cutoff_index` and `prior_cutoff`. */
final class PreviewRequest extends StrictFormRequest
{
    private const MAX_AMOUNT = 10_000_000_000;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rate = ['sometimes', 'integer', 'min:0', 'max:100000000'];
        $hours = ['sometimes', 'integer', 'min:0', 'max:99999'];
        $money = ['required', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT];
        $max = 'max:'.LineOrder::MAX_PER_KIND;
        $rules = [
            'rule_set_id' => ['required_without:entry_id', 'nullable', 'string', 'size:26'],
            'entry_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'cutoff_index' => ['sometimes', 'nullable', 'integer', 'in:1,2'],
            'prior_cutoff' => ['sometimes', 'nullable', 'array'],
            'prior_cutoff.gross_centavos' => ['required_with:prior_cutoff', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'prior_cutoff.basic_centavos' => ['required_with:prior_cutoff', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'prior_cutoff.sss_centavos' => ['required_with:prior_cutoff', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'prior_cutoff.philhealth_centavos' => ['required_with:prior_cutoff', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'prior_cutoff.pagibig_centavos' => ['required_with:prior_cutoff', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'inputs' => ['required', 'array'],
            'inputs.basic_rate_centavos' => $rate, 'inputs.honorarium_rate_centavos' => $rate, 'inputs.other_rate_centavos' => $rate,
            'inputs.basic_hours_x100' => $hours, 'inputs.honorarium_hours_x100' => $hours, 'inputs.other_hours_x100' => $hours,
        ];
        foreach (['loans', 'savings'] as $kind) {
            $rules["inputs.{$kind}"] = ['sometimes', 'array', $max];
            $rules["inputs.{$kind}.*"] = ['array'];
            $rules["inputs.{$kind}.*.code"] = ['sometimes', 'string', 'max:32'];
            $rules["inputs.{$kind}.*.label"] = ['sometimes', 'string', 'max:100'];
            $rules["inputs.{$kind}.*.loan_id"] = ['sometimes', 'nullable', 'string', 'size:26'];
            $rules["inputs.{$kind}.*.amount_centavos"] = $money;
        }
        $rules['inputs.other_deductions'] = ['sometimes', 'array', $max];
        $rules['inputs.other_deductions.*'] = ['array'];
        $rules['inputs.other_deductions.*.code'] = ['required', 'string', 'in:OTHER_1,OTHER_2,OTHER_3,OTHER_4'];
        $rules['inputs.other_deductions.*.amount_centavos'] = $money;
        $rules['inputs.other_deductions.*.note'] = ['sometimes', 'nullable', 'string', 'max:255'];
        $rules['inputs.adjustments'] = ['sometimes', 'array', $max];
        $rules['inputs.adjustments.*'] = ['array'];
        $rules['inputs.adjustments.*.label'] = ['required', 'string', 'max:100'];
        $rules['inputs.adjustments.*.amount_centavos'] = ['required', 'integer', 'min:-'.self::MAX_AMOUNT, 'max:'.self::MAX_AMOUNT];
        $rules['inputs.adjustments.*.reference_entry_id'] = ['sometimes', 'nullable', 'string', 'size:26'];
        $rules['inputs.adjustments.*.note'] = ['sometimes', 'nullable', 'string', 'max:255'];

        return $rules;
    }
}
