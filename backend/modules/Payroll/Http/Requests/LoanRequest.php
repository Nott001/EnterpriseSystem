<?php

declare(strict_types=1);

namespace Modules\Payroll\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST creates a loan or savings deposit; PATCH changes the principal (until the first posting), amortization or status. */
final class LoanRequest extends StrictFormRequest
{
    private const MAX = 10_000_000_000;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $patch = $this->isMethod('PATCH');
        $create = $patch ? [] : [
            'employee_id' => ['required', 'string', 'size:26'],
            'type' => ['required', 'string', 'in:sss_loan,pagibig_loan,salary_loan,faculty_savings_loan,other_loan,savings_deposit'],
            'start_period_id' => ['required', 'string', 'size:26'],
        ];

        return $create + [
            'principal_centavos' => [$patch ? 'sometimes' : 'required', 'integer', 'min:0', 'max:'.self::MAX],
            'amortization_centavos' => [$patch ? 'sometimes' : 'required', 'integer', 'min:1', 'max:'.self::MAX],
        ] + ($patch ? ['status' => ['sometimes', 'string', 'in:active,paused,closed']] : []);
    }
}
