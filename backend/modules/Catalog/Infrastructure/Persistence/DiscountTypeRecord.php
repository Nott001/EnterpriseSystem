<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * cat_discount_types (01b §6.4). Timestamps come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property string $code
 * @property string $name
 * @property string $kind
 * @property int $rate_ppm
 * @property bool $requires_reference
 * @property bool $active
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 */
final class DiscountTypeRecord extends Model
{
    protected $table = 'cat_discount_types';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['rate_ppm' => 'integer', 'requires_reference' => 'boolean', 'active' => 'boolean', 'version' => 'integer'];
}
