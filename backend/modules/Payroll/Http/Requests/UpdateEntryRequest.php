<?php

declare(strict_types=1);

namespace Modules\Payroll\Http\Requests;

use Modules\Payroll\Domain\Runs\LineOrder;
use Modules\Shared\Http\StrictFormRequest;

/** An entry's inputs (spec 10 §6: "inputs only"). Each list given replaces that kind of line (ADR 034 item 4). */
final class UpdateEntryRequest extends StrictFormRequest
{
    private const MAX_RATE = 100_000_000; // ₱1,000,000 per hour

    private const MAX_AMOUNT = 10_000_000_000; // ₱100,000,000

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rate = ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_RATE];
        $hours = ['sometimes', 'integer', 'min:0', 'max:99999'];
        $max = LineOrder::MAX_PER_KIND;

        return [
            'basic_rate_centavos' => $rate, 'honorarium_rate_centavos' => $rate, 'other_rate_centavos' => $rate,
            'basic_hours_x100' => $hours, 'honorarium_hours_x100' => $hours, 'other_hours_x100' => $hours,
            'rate_change_reason' => ['sometimes', 'nullable', 'string', 'max:255'],
            'loans' => ['sometimes', 'array', 'max:'.$max],
            'loans.*' => ['array'],
            'loans.*.loan_id' => ['required', 'string', 'size:26'],
            'loans.*.amount_centavos' => ['required', 'integer', 'min:-'.self::MAX_AMOUNT, 'max:'.self::MAX_AMOUNT],
            'loans.*.reason' => ['sometimes', 'nullable', 'string', 'max:255'],
            'other_deductions' => ['sometimes', 'array', 'max:'.$max],
            'other_deductions.*' => ['array'],
            'other_deductions.*.code' => ['required', 'string', 'in:OTHER_1,OTHER_2,OTHER_3,OTHER_4'],
            'other_deductions.*.amount_centavos' => ['required', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'other_deductions.*.note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'adjustments' => ['sometimes', 'array', 'max:'.$max],
            'adjustments.*' => ['array'],
            'adjustments.*.label' => ['required', 'string', 'min:1', 'max:100'],
            'adjustments.*.amount_centavos' => ['required', 'integer', 'not_in:0', 'min:-'.self::MAX_AMOUNT, 'max:'.self::MAX_AMOUNT],
            'adjustments.*.reference_entry_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'adjustments.*.note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
