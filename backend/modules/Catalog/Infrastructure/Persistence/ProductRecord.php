<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * cat_products (01b §6.4). Timestamps come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property string $type
 * @property string $sku
 * @property string|null $barcode
 * @property string $name
 * @property string|null $description
 * @property string|null $image_key
 * @property int $base_price_centavos
 * @property int|null $bundle_discount_ppm
 * @property bool $discount_eligible
 * @property bool $active
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 */
final class ProductRecord extends Model
{
    protected $table = 'cat_products';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['base_price_centavos' => 'integer', 'bundle_discount_ppm' => 'integer', 'discount_eligible' => 'boolean', 'active' => 'boolean', 'version' => 'integer'];
}
