<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * cat_pages (01b §6.4). Timestamps come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property int $profile_id
 * @property string $name
 * @property string|null $icon
 * @property int $sort
 * @property array{columns: int, tile_size: string, show_images: bool, show_prices: bool} $layout
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 */
final class PageRecord extends Model
{
    protected $table = 'cat_pages';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['profile_id' => 'integer', 'sort' => 'integer', 'layout' => 'array', 'version' => 'integer'];
}
