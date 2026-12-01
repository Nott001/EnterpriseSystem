<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * cat_page_items (01b §6.4). Timestamps come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property int $page_id
 * @property int $product_id
 * @property int $position
 * @property int|null $price_override_centavos
 * @property string|null $tile_color
 * @property array<string, mixed>|null $attributes
 */
final class PageItemRecord extends Model
{
    protected $table = 'cat_page_items';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['page_id' => 'integer', 'product_id' => 'integer', 'position' => 'integer', 'price_override_centavos' => 'integer', 'attributes' => 'array'];
}
