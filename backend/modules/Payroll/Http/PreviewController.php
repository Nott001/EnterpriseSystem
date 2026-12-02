<?php

declare(strict_types=1);

namespace Modules\Payroll\Http;

use Illuminate\Http\JsonResponse;
use Modules\Payroll\Application\Runs\PreviewPay;
use Modules\Payroll\Domain\Engine\PayLine;
use Modules\Payroll\Http\Requests\PreviewRequest;

/** `POST /payroll/preview` (spec 10 §6): the full breakdown, nothing saved. */
final class PreviewController
{
    use Responds;

    public function __invoke(PreviewRequest $request, PreviewPay $preview): JsonResponse
    {
        /** @var array{rule_set_id?: string|null, entry_id?: string|null, cutoff_index?: int|null, prior_cutoff?: array{gross_centavos: int, basic_centavos: int, sss_centavos: int, philhealth_centavos: int, pagibig_centavos: int}|null, inputs: array<string, mixed>} $input */
        $input = $request->validated();
        $result = $preview->preview($input);

        return self::one([
            'totals' => $result->totals() + ['basic_centavos' => $result->basicCentavos],
            'warnings' => $result->warnings,
            'lines' => array_map(fn (PayLine $l) => [
                'kind' => $l->kind->value, 'code' => $l->code, 'label' => $l->label, 'quantity_x100' => $l->quantityX100,
                'rate_centavos' => $l->rateCentavos, 'amount_centavos' => $l->amountCentavos, 'note' => $l->note,
            ], $result->lines),
        ]);
    }
}
