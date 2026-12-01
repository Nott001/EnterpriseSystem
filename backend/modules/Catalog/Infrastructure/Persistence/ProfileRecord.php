<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * cat_profiles (01b §6.4). Timestamps come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property string $slug
 * @property string $name
 * @property string $theme_color
 * @property string|null $logo_key
 * @property string $tax_mode
 * @property int $vat_ppm
 * @property list<string> $payment_methods
 * @property string|null $receipt_header
 * @property string|null $receipt_footer
 * @property list<array<string, mixed>> $attribute_schema
 * @property string $status
 * @property int|null $published_version
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 */
final class ProfileRecord extends Model
{
    protected $table = 'cat_profiles';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['vat_ppm' => 'integer', 'payment_methods' => 'array', 'attribute_schema' => 'array', 'published_version' => 'integer', 'version' => 'integer'];
}
