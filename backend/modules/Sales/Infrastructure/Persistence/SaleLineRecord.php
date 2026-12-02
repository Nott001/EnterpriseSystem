<?php

declare(strict_types=1);

namespace Modules\Sales\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pos_sale_lines (01b §6.5). Times come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property int $sale_id
 * @property int $line_no
 * @property string $product_ulid
 * @property string $sku
 * @property string $name
 * @property string|null $page_name
 * @property list<array{label: string, value: string}>|null $attributes
 * @property int $unit_price_centavos
 * @property int $qty
 * @property int $line_gross_centavos
 * @property string|null $discount_code
 * @property string $discount_kind
 * @property int $discount_rate_ppm
 * @property int $discount_centavos
 * @property int $line_net_centavos
 * @property bool $vat_exempt
 * @property string|null $discount_reference_enc
 * @property int $refunded_qty
 */
final class SaleLineRecord extends Model
{
    protected $table = 'pos_sale_lines';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['attributes' => 'array', 'vat_exempt' => 'boolean', 'sale_id' => 'integer', 'line_no' => 'integer', 'unit_price_centavos' => 'integer', 'qty' => 'integer', 'line_gross_centavos' => 'integer', 'discount_rate_ppm' => 'integer', 'discount_centavos' => 'integer', 'line_net_centavos' => 'integer', 'refunded_qty' => 'integer'];
}
