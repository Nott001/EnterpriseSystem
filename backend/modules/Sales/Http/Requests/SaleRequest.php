<?php

declare(strict_types=1);

namespace Modules\Sales\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST /pos/sales: the cart, its payments and the amount the POS computed. */
final class SaleRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return CartRules::rules(true) + ['expected_amount_due_centavos' => ['required', 'integer', 'min:0', 'max:10000000000']];
    }
}
