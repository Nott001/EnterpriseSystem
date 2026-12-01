<?php

declare(strict_types=1);

namespace Modules\Sales\Http\Requests;

/**
 * The cart shape shared by POST /pos/quotes and POST /pos/sales (spec 09 §2 step 8, ADR 030 item 12). Quantities,
 * discounts and amounts are checked by the domain, which returns the spec's error codes.
 */
final class CartRules
{
    public const BRANDS = ['Visa', 'Mastercard', 'JCB', 'AmEx', 'Other'];

    public const PROVIDERS = ['GCash', 'Maya', 'Other'];

    /** @return array<string, mixed> */
    public static function rules(bool $paymentsRequired): array
    {
        $method = 'payments.*.method';

        return [
            'profile_id' => ['required', 'string', 'size:26'],
            'profile_version' => ['nullable', 'integer', 'min:1'],
            'lines' => ['present', 'array', 'max:200'],
            'lines.*' => ['array'],
            'lines.*.product_id' => ['required', 'string', 'size:26'],
            'lines.*.page_id' => ['nullable', 'string', 'size:26'],
            'lines.*.modifier_option_ids' => ['sometimes', 'array', 'max:30'],
            'lines.*.modifier_option_ids.*' => ['string', 'size:26'],
            'lines.*.qty' => ['required', 'integer', 'min:-1000000', 'max:1000000'],
            'lines.*.discount_code' => ['nullable', 'string', 'max:32'],
            'lines.*.reference' => ['nullable', 'string', 'max:40'],
            'payments' => $paymentsRequired ? ['required', 'array', 'min:1', 'max:5'] : ['nullable', 'array', 'max:5'],
            'payments.*' => ['array'],
            $method => ['required', 'string', 'in:CASH,CARD_EXTERNAL,EWALLET_EXTERNAL'],
            'payments.*.amount_centavos' => ['required', 'integer', 'min:-10000000000', 'max:10000000000'],
            'payments.*.provider' => ['nullable', "required_if:{$method},EWALLET_EXTERNAL", "prohibited_unless:{$method},EWALLET_EXTERNAL", 'string', 'in:'.implode(',', self::PROVIDERS)],
            'payments.*.reference_no' => ['nullable', "required_if:{$method},CARD_EXTERNAL,EWALLET_EXTERNAL", "prohibited_if:{$method},CASH", 'string', 'regex:/^[A-Za-z0-9-]{1,40}$/'],
            'payments.*.card_brand' => ['nullable', "prohibited_unless:{$method},CARD_EXTERNAL", 'string', 'in:'.implode(',', self::BRANDS)],
            'payments.*.card_last4' => ['nullable', "prohibited_unless:{$method},CARD_EXTERNAL", 'string', 'regex:/^\d{4}$/'],
        ];
    }
}
