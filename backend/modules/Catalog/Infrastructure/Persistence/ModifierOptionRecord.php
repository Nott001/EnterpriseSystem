<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * cat_modifier_options (01b §6.4). Timestamps come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property int $group_id
 * @property string $name
 * @property int $price_delta_centavos
 * @property int $sort
 * @property bool $active
 */
final class ModifierOptionRecord extends Model
{
    protected $table = 'cat_modifier_options';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['price_delta_centavos' => 'integer', 'sort' => 'integer', 'active' => 'boolean', 'group_id' => 'integer'];
}
