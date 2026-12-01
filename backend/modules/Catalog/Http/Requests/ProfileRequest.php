<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests;

use Modules\Shared\Http\StrictFormRequest;

/** POST creates a profile (name required, the rest defaulted); PATCH edits settings. Shapes are checked further by ProfileBuilder. */
final class ProfileRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $patch = $this->isMethod('PATCH');

        return [
            'name' => [$patch ? 'sometimes' : 'required', 'required', 'string', 'max:100'],
            'slug' => ['sometimes', 'required', 'string', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'max:64'],
            'theme_color' => ['sometimes', 'required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'tax_mode' => ['sometimes', 'required', 'string', 'in:none,vat_inclusive'],
            'vat_ppm' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000'],
            'payment_methods' => ['sometimes', 'array', 'min:1', 'max:3'],
            'payment_methods.*' => ['string', 'distinct', 'in:CASH,CARD_EXTERNAL,EWALLET_EXTERNAL'],
            'receipt_header' => ['sometimes', 'nullable', 'string', 'max:500'],
            'receipt_footer' => ['sometimes', 'nullable', 'string', 'max:500'],
            'attribute_schema' => ['sometimes', 'array', 'max:20'],
            'attribute_schema.*' => ['array:key,label,type,required,options,format,max_length,show_on_tile,show_on_receipt'],
            'attribute_schema.*.key' => ['required'],
            'attribute_schema.*.label' => ['required'],
            'attribute_schema.*.type' => ['required'],
            'attribute_schema.*.required' => ['sometimes'],
            'attribute_schema.*.options' => ['sometimes', 'array', 'max:50'],
            'attribute_schema.*.options.*' => ['string', 'max:64'],
            'attribute_schema.*.format' => ['sometimes'],
            'attribute_schema.*.max_length' => ['sometimes'],
            'attribute_schema.*.show_on_tile' => ['sometimes'],
            'attribute_schema.*.show_on_receipt' => ['sometimes'],
            'discount_type_ids' => ['sometimes', 'array', 'max:20'],
            'discount_type_ids.*' => ['string', 'size:26'],
        ];
    }
}
