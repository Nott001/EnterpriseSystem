<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * cat_modifier_groups (01b §6.4). Timestamps come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property int $product_id
 * @property string $name
 * @property int $min_select
 * @property int $max_select
 * @property int $sort
 */
final class ModifierGroupRecord extends Model
{
    protected $table = 'cat_modifier_groups';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['min_select' => 'integer', 'max_select' => 'integer', 'sort' => 'integer', 'product_id' => 'integer'];
}
